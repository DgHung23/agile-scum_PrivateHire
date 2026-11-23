<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Events;

/**
 * US-34 Report Incident (H10, H5). A driver reports an incident on an assigned trip and chooses
 * a reason in one of three groups: driver, vehicle or customer. Before Arrived only the driver
 * and vehicle groups can be chosen; from Arrived all three. Control Centre is alerted at once
 * and handles the incident (US-66). This is the only way for a driver to drop an assigned trip.
 */
final class IncidentService
{
    public const BREAKDOWN = 'Breakdown';

    public const GROUPS = [
        'driver'   => ['label' => 'Driver', 'reasons' => ['Sudden illness', 'Personal emergency', 'Unable to continue the shift']],
        'vehicle'  => ['label' => 'Vehicle', 'reasons' => [self::BREAKDOWN, 'Accident', 'Unsafe to drive (warning light or tyre)']],
        'customer' => ['label' => 'Customer', 'reasons' => ['Harassment', 'Disruptive behaviour', 'Threatening or abusive behaviour']],
    ];

    public const OPEN_STATUSES = ['driver_assigned', 'en_route', 'arrived', 'on_board'];

    /** The groups a driver may choose for a trip in this status (H10). */
    public static function groupsFor(string $status): array
    {
        return in_array($status, ['arrived', 'on_board'], true) ? ['driver', 'vehicle', 'customer'] : ['driver', 'vehicle'];
    }

    /** @return array{ok:bool, message:string, incident_id?:int} */
    public static function report(int $driverId, int $bookingId, string $group, string $reason, ?int $staffId = null): array
    {
        return Database::transaction(function () use ($driverId, $bookingId, $group, $reason, $staffId) {
            // N5: only the driver of this trip can report on it.
            $b = Database::one('SELECT * FROM bookings WHERE booking_id = ? AND driver_id = ? FOR UPDATE', [$bookingId, $driverId]);
            if (!$b || !in_array($b['status'], self::OPEN_STATUSES, true)) {
                return ['ok' => false, 'message' => 'You can only report an incident on a trip that is assigned to you and not finished.'];
            }
            if (!isset(self::GROUPS[$group])) {
                return ['ok' => false, 'message' => 'Choose the group of the incident: driver, vehicle or customer.'];
            }
            if (!in_array($group, self::groupsFor($b['status']), true)) {
                return ['ok' => false, 'message' => 'A customer incident can only be reported once you have arrived at the pickup.'];
            }
            if (!in_array($reason, self::GROUPS[$group]['reasons'], true)) {
                return ['ok' => false, 'message' => 'Choose a reason from the list.'];
            }
            if (Database::value('SELECT 1 FROM incidents WHERE booking_id = ? AND resolved_at IS NULL', [$bookingId])) {
                return ['ok' => false, 'message' => 'An incident for this trip is already with Control Centre.'];
            }
            $leg = $b['service_type'] === 'daily_hire' ? TripStatusService::currentLeg($bookingId) : null;
            $id = Database::insert('incidents', [
                'booking_id'               => $bookingId,
                'leg_id'                   => $leg['leg_id'] ?? null,
                'driver_id'                => $driverId,
                'vehicle_id'               => $b['vehicle_id'],
                'incident_group'           => $group,
                'reason'                   => $reason,
                'booking_status_at_report' => $b['status'],
                'reported_at'              => Clock::sql(),
            ]);
            Audit::log('incident_reported', 'incident', $id, $reason, ['booking_id' => $bookingId, 'group' => $group, 'status' => $b['status']], $staffId);
            IncidentHandling::applyBreakdown($id);
            Events::dispatch('incident.reported', $id);
            return ['ok' => true, 'message' => 'Control Centre has been alerted and will call you. If anyone is injured or in danger, call 999 first.', 'incident_id' => $id];
        });
    }

    /** Incidents Control Centre has not handled yet, oldest first (the alert list). */
    public static function open(): array
    {
        return Database::all(
            "SELECT i.*, b.booking_ref, b.pickup_at, b.pickup_address, b.status AS booking_status, d.full_name AS driver_name,
                    v.registration_no, c.full_name AS customer_name
               FROM incidents i
               JOIN bookings b ON b.booking_id = i.booking_id
               JOIN drivers d ON d.driver_id = i.driver_id
               JOIN customers c ON c.customer_id = b.customer_id
          LEFT JOIN vehicles v ON v.vehicle_id = i.vehicle_id
              WHERE i.resolved_at IS NULL ORDER BY i.reported_at, i.incident_id"
        );
    }

    /** Number of reports of each driver (shown to Control Centre, H10). @return array<int,int> */
    public static function countsByDriver(): array
    {
        $out = [];
        foreach (Database::all('SELECT driver_id, COUNT(*) AS n FROM incidents GROUP BY driver_id') as $r) {
            $out[(int) $r['driver_id']] = (int) $r['n'];
        }
        return $out;
    }
}
