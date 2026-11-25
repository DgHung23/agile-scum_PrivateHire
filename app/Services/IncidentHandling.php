<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\CardGateway;
use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Models\Booking;

/**
 * US-66 Handle Incident (H10, H3, M2, M6, F9, L6).
 *
 * Driver or vehicle incident: Control Centre assigns a replacement driver, or car and driver,
 * with the checks of US-28; the customer keeps the same price and receives G3 again. A car that
 * broke down is set to Maintenance automatically. If there is no replacement the booking is
 * cancelled for the company (US-67, not built in this release).
 *
 * Customer incident: the booking becomes Completed with no refund, an uncollected
 * pay-the-driver fare becomes an outstanding balance and the incident stays on the customer's
 * profile. The video reference or file must be attached within 48 hours; without evidence by
 * then the customer is refunded in full as if the company had cancelled.
 */
final class IncidentHandling
{
    public const EVIDENCE_HOURS = 48;

    public static function find(int $id): ?array
    {
        return Database::one(
            "SELECT i.*, b.booking_ref, b.pickup_at, b.pickup_address, b.dropoff_address, b.status AS booking_status,
                    b.payment_option, b.total_amount, b.customer_id, d.full_name AS driver_name, c.full_name AS customer_name, v.registration_no
               FROM incidents i
               JOIN bookings b ON b.booking_id = i.booking_id
               JOIN drivers d ON d.driver_id = i.driver_id
               JOIN customers c ON c.customer_id = b.customer_id
          LEFT JOIN vehicles v ON v.vehicle_id = i.vehicle_id
              WHERE i.incident_id = ?",
            [$id]
        );
    }

    /** A broken-down car goes into Maintenance automatically (M2). Called when the incident is reported. */
    public static function applyBreakdown(int $incidentId): void
    {
        $i = Database::one('SELECT * FROM incidents WHERE incident_id = ?', [$incidentId]);
        if ($i && $i['incident_group'] === 'vehicle' && $i['reason'] === IncidentService::BREAKDOWN && $i['vehicle_id']) {
            Database::update('vehicles', ['status' => 'maintenance'], 'vehicle_id = ?', [$i['vehicle_id']]);
            Audit::log('vehicle_maintenance_auto', 'vehicle', (int) $i['vehicle_id'], 'Breakdown reported', ['incident_id' => $incidentId]);
        }
    }

    /** Drivers (with their cab) that can take over the trip, checked with the rules of US-28. */
    public static function candidates(int $incidentId): array
    {
        $i = self::find($incidentId);
        $booking = Booking::find((int) $i['booking_id']);
        // The trip is looked at again from the start, so the same checks as a new assignment apply.
        $booking['status'] = 'driver_assigned';
        $out = [];
        foreach ((new AssignmentService())->candidates($booking) as $c) {
            // A driver who reported an illness is not offered their own trip again.
            if ($i['incident_group'] === 'driver' && (int) $c['driver']['driver_id'] === (int) $i['driver_id']) {
                continue;
            }
            $out[] = $c;
        }
        return $out;
    }

    /** @return array{ok:bool, message:string} */
    public static function replace(int $incidentId, int $driverId, int $staffId): array
    {
        $i = self::find($incidentId);
        if (!$i || $i['resolved_at'] !== null || $i['incident_group'] === 'customer') {
            return ['ok' => false, 'message' => 'This incident cannot be handled by a replacement.'];
        }
        $bookingId = (int) $i['booking_id'];
        $reason = 'Incident: ' . $i['reason'] . ' (' . $i['incident_group'] . ')';
        $before = Database::one('SELECT status, en_route_at, estimated_arrival_at, arrived_at, boarded_at FROM bookings WHERE booking_id = ?', [$bookingId]);
        // The new driver starts the trip again from "driver assigned"; the price does not change.
        Database::query(
            "UPDATE bookings SET status = 'driver_assigned', en_route_at = NULL, estimated_arrival_at = NULL, arrived_at = NULL, boarded_at = NULL WHERE booking_id = ? AND status IN ('driver_assigned', 'en_route', 'arrived', 'on_board')",
            [$bookingId]
        );
        $r = (new AssignmentService())->assign($bookingId, $driverId, $staffId, 'driver_reassigned', $reason);
        if (!$r['ok']) {
            Database::update('bookings', $before, 'booking_id = ?', [$bookingId]);
            return $r;
        }
        Database::update('incidents', ['handled_by_staff_id' => $staffId, 'resolution' => 'replaced', 'resolved_at' => Clock::sql()], 'incident_id = ?', [$incidentId]);
        Audit::log('incident_replaced', 'incident', $incidentId, $reason, ['booking_id' => $bookingId, 'new_driver_id' => $driverId], $staffId);
        return ['ok' => true, 'message' => $r['message'] . ' The customer gets the new driver details; the price is unchanged.'];
    }

    /** Customer incident: the booking ends, nothing is refunded and the evidence is due in 48 hours. */
    public static function closeCustomerIncident(int $incidentId, int $staffId): array
    {
        return Database::transaction(function () use ($incidentId, $staffId) {
            $i = self::find($incidentId);
            if (!$i || $i['incident_group'] !== 'customer' || $i['resolved_at'] !== null || $i['resolution'] !== null) {
                return ['ok' => false, 'message' => 'This incident cannot be closed as a customer incident.'];
            }
            $now = Clock::now();
            $sqlNow = $now->format('Y-m-d H:i:s');
            $bookingId = (int) $i['booking_id'];
            Database::update('bookings', ['status' => 'completed', 'completed_at' => $sqlNow], 'booking_id = ?', [$bookingId]);
            Database::query("UPDATE booking_legs SET status = 'cancelled', cancelled_at = ? WHERE booking_id = ? AND status = 'scheduled'", [$sqlNow, $bookingId]);
            $msg = 'The booking ends as Completed with no refund.';
            if ($i['payment_option'] === 'pay_driver' && !DriverCollection::recorded($bookingId)) {
                // F9: the fare nobody collected becomes an outstanding balance.
                BalanceService::record((int) $i['customer_id'], $bookingId, 'disruptive', Money::toPence($i['total_amount']), $staffId);
                $msg .= sprintf(' %s is recorded as an outstanding balance.', money(Money::toPence($i['total_amount'])));
            }
            Database::update('incidents', [
                'handled_by_staff_id' => $staffId,
                'resolution'          => 'customer_closed',
                'evidence_due_at'     => $now->modify('+' . self::EVIDENCE_HOURS . ' hours')->format('Y-m-d H:i:s'),
            ], 'incident_id = ?', [$incidentId]);
            Audit::log('incident_customer_closed', 'incident', $incidentId, $i['reason'], ['booking_id' => $bookingId], $staffId);
            return ['ok' => true, 'message' => $msg . ' Attach the video reference within ' . self::EVIDENCE_HOURS . ' hours, or the customer is refunded in full (M6).'];
        });
    }

    /** @return array{ok:bool, message:string} */
    public static function attachEvidence(int $incidentId, string $videoRef, int $staffId): array
    {
        self::expireEvidence(Clock::now());
        $i = self::find($incidentId);
        $videoRef = trim($videoRef);
        if (!$i || $i['resolution'] !== 'customer_closed' || $i['resolved_at'] !== null) {
            return ['ok' => false, 'message' => 'This incident is not waiting for evidence (the 48 hours may have passed).'];
        }
        if ($videoRef === '' || mb_strlen($videoRef) > 255) {
            return ['ok' => false, 'message' => 'Enter the video reference or file name (up to 255 characters).'];
        }
        $now = Clock::sql();
        Database::update('incidents', ['video_ref' => $videoRef, 'evidence_attached_at' => $now, 'resolved_at' => $now], 'incident_id = ?', [$incidentId]);
        Audit::log('incident_evidence_attached', 'incident', $incidentId, null, ['video_ref' => $videoRef], $staffId);
        return ['ok' => true, 'message' => 'Evidence attached. The incident stays on the customer profile.'];
    }

    /**
     * M6: a customer incident without evidence after 48 hours is treated as if the company had
     * cancelled: a prepaid fare is refunded in full and an uncollected balance is waived.
     * Called whenever Control Centre opens the incident pages.
     *
     * @return int number of incidents refunded
     */
    public static function expireEvidence(\DateTimeImmutable $now): int
    {
        $due = Database::all(
            "SELECT incident_id FROM incidents WHERE resolution = 'customer_closed' AND resolved_at IS NULL AND evidence_attached_at IS NULL AND evidence_due_at <= ?",
            [$now->format('Y-m-d H:i:s')]
        );
        foreach ($due as $row) {
            Database::transaction(function () use ($row, $now) {
                $i = self::find((int) $row['incident_id']);
                $bookingId = (int) $i['booking_id'];
                $sqlNow = $now->format('Y-m-d H:i:s');
                if ($i['payment_option'] === 'prepay') {
                    $paid = self::paid($bookingId);
                    if ($paid > 0) {
                        $charge = Database::one("SELECT * FROM payments WHERE booking_id = ? AND purpose = 'fare' AND status = 'succeeded' ORDER BY payment_id LIMIT 1", [$bookingId]);
                        $r = CardGateway::refund((string) ($charge['provider_ref'] ?? ''), $paid);
                        CardPayment::recordPayment($bookingId, isset($charge['card_id']) ? (int) $charge['card_id'] : null, 'refund', $paid, 'succeeded', $r['ref'] ?? null, 'refund');
                    }
                }
                Database::query("UPDATE outstanding_balances SET status = 'waived' WHERE booking_id = ? AND reason = 'disruptive' AND status = 'open'", [$bookingId]);
                Database::update('bookings', ['status' => 'cancelled', 'cancelled_at' => $sqlNow, 'cancelled_by' => 'company', 'cancel_reason' => 'No evidence within 48 hours (M6)'], 'booking_id = ?', [$bookingId]);
                Database::update('incidents', ['resolution' => 'refunded_no_evidence', 'resolved_at' => $sqlNow], 'incident_id = ?', [(int) $row['incident_id']]);
                Audit::log('incident_refunded_no_evidence', 'incident', (int) $row['incident_id'], 'No evidence within 48 hours', ['booking_id' => $bookingId], null);
                Notifier::cancelled($bookingId, 'The company cancelled this booking after an incident. You are refunded in full.');
            });
        }
        return count($due);
    }

    /** Incidents on a customer's profile (L6), newest first. */
    public static function forCustomer(int $customerId): array
    {
        return Database::all(
            "SELECT i.*, b.booking_ref FROM incidents i JOIN bookings b ON b.booking_id = i.booking_id
              WHERE b.customer_id = ? AND i.incident_group = 'customer' AND i.resolution IN ('customer_closed', 'refunded_no_evidence') ORDER BY i.reported_at DESC",
            [$customerId]
        );
    }

    private static function paid(int $bookingId): int
    {
        $in = Money::toPence((string) Database::value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE booking_id = ? AND purpose = 'fare' AND direction = 'in' AND status = 'succeeded'", [$bookingId]));
        $out = Money::toPence((string) Database::value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE booking_id = ? AND direction = 'refund' AND status = 'succeeded'", [$bookingId]));
        return max(0, $in - $out);
    }
}
