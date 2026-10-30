<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Events;
use App\Models\Booking;
use DateTimeImmutable;

/**
 * US-28 Assign Driver & Vehicle, including Check Assignment Eligibility (H2, H3, H11, M2).
 * The cab goes with the driver (H11): normally the driver's fixed cab; when it is in
 * Maintenance a free reserve cab of the booked type is lent (M2).
 */
final class AssignmentService
{
    public const BREAK_MINUTES = 20;

    /**
     * Every Working driver with a reason when they cannot take the booking.
     *
     * @return list<array{driver:array, vehicle:?array, eligible:bool, reason:string}>
     */
    public function candidates(array $booking): array
    {
        $windows = $this->windows($booking);
        $busy = (new AvailabilityService())->occupied($windows, (int) $booking['booking_id']);
        $drivers = Database::all(
            "SELECT d.*, v.registration_no, v.make, v.model, v.colour, v.type_code, v.status AS vehicle_status
               FROM drivers d LEFT JOIN vehicles v ON v.vehicle_id = d.fixed_vehicle_id
              WHERE d.status = 'working'
              ORDER BY d.full_name"
        );
        $out = [];
        foreach ($drivers as $d) {
            $out[] = $this->evaluate($d, $booking, $windows, $busy);
        }
        usort($out, fn ($a, $b) => [$b['eligible'], $a['driver']['full_name']] <=> [$a['eligible'], $b['driver']['full_name']]);
        return $out;
    }

    /** @return array{driver:array, vehicle:?array, eligible:bool, reason:string} */
    private function evaluate(array $d, array $booking, array $windows, array $busy): array
    {
        $fail = fn (string $reason) => ['driver' => $d, 'vehicle' => null, 'eligible' => false, 'reason' => $reason];

        // The cab goes with the driver (H11); a cab in Maintenance is never used (M2).
        $vehicle = null;
        if ($d['fixed_vehicle_id'] && $d['vehicle_status'] === 'active') {
            if ($d['type_code'] !== $booking['type_code']) {
                return $fail('Has a ' . self::typeName($d['type_code']) . '; the booking needs a ' . self::typeName($booking['type_code']));
            }
            $vehicle = ['vehicle_id' => (int) $d['fixed_vehicle_id'], 'registration_no' => $d['registration_no'], 'make' => $d['make'], 'model' => $d['model'], 'colour' => $d['colour'], 'reserve' => false];
        } elseif ($d['fixed_vehicle_id'] && $d['vehicle_status'] === 'maintenance') {
            $vehicle = $this->freeReserve($booking['type_code'], $windows, $busy);
            if (!$vehicle) {
                return $fail('Own cab in Maintenance and no reserve ' . self::typeName($booking['type_code']) . ' is free');
            }
        } else {
            return $fail('No fixed cab');
        }

        foreach ($windows as [$start, $end]) {
            $shift = ShiftCalendar::shiftContaining($d, $start);
            if (!$shift) {
                return $fail('Not on shift at ' . $start->format('D H:i'));
            }
            if ($end > ShiftCalendar::latestEnd($d, $shift)) {
                return $fail($d['has_opt_out']
                    ? 'Trip would end more than 5 hours after the shift'
                    : 'Trip would end after the shift (no opt-out signed)');
            }
            $own = array_values(array_filter($busy, fn ($b) => $b['driver_id'] === (int) $d['driver_id']));
            foreach ($own as $b) {
                if (AvailabilityService::overlaps($start, $end, $b['start'], $b['end'])) {
                    return $fail('Clashes with another trip (30-minute buffer) at ' . $b['start']->format('H:i'));
                }
            }
            if (!self::hasBreak($shift, array_merge($own, [['start' => $start, 'end' => $end]]))) {
                return $fail('No 20-minute break would be left in the shift');
            }
        }
        return ['driver' => $d, 'vehicle' => $vehicle, 'eligible' => true, 'reason' => ''];
    }

    /**
     * H2, H11: the shift must still hold one break of at least 20 minutes in a row that is
     * outside every trip and its 30-minute buffers.
     */
    public static function hasBreak(array $shift, array $trips): bool
    {
        $buffer = AvailabilityService::BUFFER_MINUTES;
        $blocks = [];
        foreach ($trips as $t) {
            $s = max($t['start']->modify("-$buffer minutes"), $shift['start']);
            $e = min($t['end']->modify("+$buffer minutes"), $shift['end']);
            if ($s < $e) {
                $blocks[] = [$s, $e];
            }
        }
        usort($blocks, fn ($a, $b) => $a[0] <=> $b[0]);
        $cursor = $shift['start'];
        foreach ($blocks as [$s, $e]) {
            if (($s->getTimestamp() - $cursor->getTimestamp()) / 60 >= self::BREAK_MINUTES) {
                return true;
            }
            $cursor = max($cursor, $e);
        }
        return ($shift['end']->getTimestamp() - $cursor->getTimestamp()) / 60 >= self::BREAK_MINUTES;
    }

    /**
     * Assign the driver (and their cab) to the booking. Eligibility is checked again inside a
     * transaction that locks the driver, so two controllers cannot double-book a driver.
     *
     * @return array{ok:bool, message:string}
     */
    public function assign(int $bookingId, int $driverId, ?int $staffId, string $action = 'driver_assigned', ?string $reason = null): array
    {
        try {
            $result = Database::transaction(function () use ($bookingId, $driverId, $staffId, $action, $reason) {
                Database::one('SELECT driver_id FROM drivers WHERE driver_id = ? FOR UPDATE', [$driverId]);
                $booking = Database::one('SELECT * FROM bookings WHERE booking_id = ? FOR UPDATE', [$bookingId]);
                if (!$booking || !in_array($booking['status'], ['confirmed', 'driver_assigned'], true)) {
                    throw new BookingRefused('This booking can no longer be assigned.');
                }
                $choice = null;
                foreach ($this->candidates($booking) as $c) {
                    if ((int) $c['driver']['driver_id'] === $driverId) {
                        $choice = $c;
                    }
                }
                if (!$choice || !$choice['eligible']) {
                    throw new BookingRefused('This driver cannot take the trip: ' . ($choice['reason'] ?? 'not found') . '.');
                }
                $now = Clock::sql();
                Database::update('bookings', [
                    'driver_id'          => $driverId,
                    'vehicle_id'         => $choice['vehicle']['vehicle_id'],
                    'status'             => 'driver_assigned',
                    'driver_assigned_at' => $now,
                ], 'booking_id = ?', [$bookingId]);
                Database::query(
                    "UPDATE booking_legs SET driver_id = ?, vehicle_id = ? WHERE booking_id = ? AND status = 'scheduled'",
                    [$driverId, $choice['vehicle']['vehicle_id'], $bookingId]
                );
                Audit::log($action, 'booking', $bookingId, $reason, [
                    'booking_ref' => $booking['booking_ref'],
                    'old_driver'  => $booking['driver_id'],
                    'driver_id'   => $driverId,
                    'vehicle_id'  => $choice['vehicle']['vehicle_id'],
                    'reserve_cab' => $choice['vehicle']['reserve'],
                ], $staffId);
                return $choice;
            });
        } catch (BookingRefused $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        Events::dispatch('booking.driver_assigned', $bookingId);
        $v = $result['vehicle'];
        return ['ok' => true, 'message' => sprintf('%s assigned with %s %s %s (%s)%s.',
            $result['driver']['full_name'], $v['colour'], $v['make'], $v['model'], $v['registration_no'], $v['reserve'] ? ', reserve cab' : '')];
    }

    private static function typeName(string $code): string
    {
        return $code === 'MPV' ? 'MPV' : ucfirst(strtolower($code));
    }

    /** Trip windows of a booking: one per remaining hire day for Daily hire. */
    public function windows(array $booking): array
    {
        $start = new DateTimeImmutable($booking['pickup_at']);
        $all = AvailabilityService::windows($start, (int) $booking['duration_minutes'], (float) ($booking['hire_days'] ?? 0));
        $done = array_column(Database::all(
            "SELECT leg_date FROM booking_legs WHERE booking_id = ? AND status <> 'scheduled'",
            [$booking['booking_id']]
        ), 'leg_date');
        return array_values(array_filter($all, fn ($w) => !in_array($w[0]->format('Y-m-d'), $done, true)));
    }

    private function freeReserve(string $type, array $windows, array $busy): ?array
    {
        $reserves = Database::all("SELECT * FROM vehicles WHERE is_reserve = 1 AND status = 'active' AND type_code = ?", [$type]);
        $used = Database::all(
            "SELECT vehicle_id, pickup_at, duration_minutes FROM bookings WHERE status IN ('driver_assigned', 'en_route', 'arrived', 'on_board') AND vehicle_id IS NOT NULL"
        );
        foreach ($reserves as $v) {
            $clash = false;
            foreach ($used as $u) {
                if ((int) $u['vehicle_id'] !== (int) $v['vehicle_id']) {
                    continue;
                }
                $s = new DateTimeImmutable($u['pickup_at']);
                foreach ($windows as [$ws, $we]) {
                    if (AvailabilityService::overlaps($ws, $we, $s, $s->modify('+' . (int) $u['duration_minutes'] . ' minutes'))) {
                        $clash = true;
                    }
                }
            }
            if (!$clash) {
                return ['vehicle_id' => (int) $v['vehicle_id'], 'registration_no' => $v['registration_no'], 'make' => $v['make'], 'model' => $v['model'], 'colour' => $v['colour'], 'reserve' => true];
            }
        }
        return null;
    }
}
