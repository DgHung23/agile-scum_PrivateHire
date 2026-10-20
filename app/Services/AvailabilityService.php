<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;

/**
 * US-14 Check Vehicle Availability (rules D1 to D3).
 *
 * A booking is possible only if at least one driver and cab pair of the chosen type is free:
 * the cab is Active, the driver is Working and on shift at the start, free for the whole trip
 * plus a 30-minute buffer, and the trip ends within the shift limit (D1, H11). Confirmed
 * bookings without a driver still use one pair of their type in that time slot (D1).
 *
 * The second check at the moment a booking is created runs inside the booking transaction
 * (BookingService, D3).
 */
final class AvailabilityService
{
    public const BUFFER_MINUTES = 30;
    public const ACTIVE_STATUSES = ['confirmed', 'driver_assigned', 'en_route', 'arrived', 'on_board'];

    /** Estimated trip length: about 20 mph in London plus 10 minutes, at least 20 minutes. */
    public static function transferMinutes(float $miles): int
    {
        return max(20, (int) ceil($miles * 3) + 10);
    }

    /** Daily hire: 8 hours a day, 4 hours for a half day (C8, E4). */
    public static function hireDayMinutes(float $days): int
    {
        return $days == 0.5 ? 240 : 480;
    }

    /**
     * The time windows a trip occupies. Daily hire has one window per hire day (C8, H4).
     *
     * @return list<array{0:DateTimeImmutable,1:DateTimeImmutable}>
     */
    public static function windows(DateTimeImmutable $start, int $minutes, float $hireDays = 0): array
    {
        $days = $hireDays >= 1 ? (int) $hireDays : 1;
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $s = $start->modify("+$i day");
            $out[] = [$s, $s->modify("+$minutes minutes")];
        }
        return $out;
    }

    /**
     * Check availability for a requested trip.
     *
     * @param list<array{0:DateTimeImmutable,1:DateTimeImmutable}> $windows
     * @return array{available:bool, free_pairs:int, reason:string}
     */
    public function check(string $cabType, array $windows, bool $samePairAllDays = false, ?int $excludeBookingId = null): array
    {
        $pairs = $this->pairs($cabType);
        $busy = $this->occupied($windows, $excludeBookingId);

        $freePerWindow = [];
        $freeAllDays = null;
        foreach ($windows as $i => $w) {
            $free = [];
            foreach ($pairs as $p) {
                if ($this->pairFree($p, $w, $busy)) {
                    $free[] = (int) $p['driver_id'];
                }
            }
            // Confirmed bookings without a driver each use one pair of their type (D1).
            $unassigned = $this->countUnassigned($cabType, $w, $busy);
            $freePerWindow[$i] = count($free) - $unassigned;
            $freeAllDays = $freeAllDays === null ? $free : array_values(array_intersect($freeAllDays, $free));
        }

        $minFree = $freePerWindow ? min($freePerWindow) : 0;
        if ($samePairAllDays) {
            // Daily hire away (C8 b): the same driver and cab for the whole trip.
            $minFree = min($minFree, count($freeAllDays ?? []));
        }

        return [
            'available'  => $minFree >= 1,
            'free_pairs' => max($minFree, 0),
            'reason'     => $minFree >= 1 ? '' : 'No ' . strtolower($cabType) . ' is free for the whole trip at that time.',
        ];
    }

    /**
     * D2: when nothing is free, suggest other times (same day, every 30 minutes, up to 3 hours
     * either side) and other cab types that seat the passengers.
     */
    public function alternatives(string $cabType, DateTimeImmutable $start, int $minutes, float $hireDays, int $passengers, bool $samePair, DateTimeImmutable $now): array
    {
        $times = [];
        foreach ([30, -30, 60, -60, 90, -90, 120, -120, 150, -150, 180, -180] as $shift) {
            $s = $start->modify(sprintf('%+d minutes', $shift));
            if ($s < $now->modify('+30 minutes')) {
                continue;
            }
            if ($this->check($cabType, self::windows($s, $minutes, $hireDays), $samePair)['available']) {
                $times[] = $s;
            }
            if (count($times) >= 3) {
                break;
            }
        }
        usort($times, fn ($a, $b) => $a <=> $b);

        $types = [];
        foreach (Database::all('SELECT type_code, name, seats FROM vehicle_types WHERE type_code <> ? AND seats >= ? ORDER BY seats', [$cabType, $passengers]) as $t) {
            if ($this->check($t['type_code'], self::windows($start, $minutes, $hireDays), $samePair)['available']) {
                $types[] = $t;
            }
        }
        return ['times' => $times, 'types' => $types];
    }

    /** Driver and cab pairs of this type that may work: driver Working, cab Active (M2). */
    public function pairs(string $cabType): array
    {
        return Database::all(
            'SELECT d.driver_id, d.full_name, d.fixed_shift, d.weekly_day_off, d.has_opt_out, d.status AS driver_status,
                    v.vehicle_id, v.registration_no, v.make, v.model, v.colour, v.type_code
               FROM drivers d JOIN vehicles v ON v.vehicle_id = d.fixed_vehicle_id
              WHERE d.status = "working" AND v.status = "active" AND v.type_code = ?
              ORDER BY d.driver_id',
            [$cabType]
        );
    }

    /**
     * Bookings (and daily-hire legs) that could clash with the windows, with their own windows.
     *
     * @return list<array{driver_id:?int, type_code:string, start:DateTimeImmutable, end:DateTimeImmutable}>
     */
    public function occupied(array $windows, ?int $excludeBookingId = null): array
    {
        $from = min(array_map(fn ($w) => $w[0], $windows))->modify('-1 day')->format('Y-m-d H:i:s');
        $to = max(array_map(fn ($w) => $w[1], $windows))->modify('+1 day')->format('Y-m-d H:i:s');
        $in = "'" . implode("','", self::ACTIVE_STATUSES) . "'";

        $rows = Database::all(
            "SELECT booking_id, driver_id, type_code, pickup_at, duration_minutes, service_type, hire_days
               FROM bookings
              WHERE status IN ($in) AND pickup_at < ? AND DATE_ADD(pickup_at, INTERVAL (duration_minutes + 1440 * GREATEST(COALESCE(hire_days, 1) - 1, 0)) MINUTE) > ?
                AND booking_id <> ?",
            [$to, $from, $excludeBookingId ?? 0]
        );

        $legs = [];
        foreach (Database::all("SELECT l.booking_id, l.leg_date, l.status FROM booking_legs l JOIN bookings b ON b.booking_id = l.booking_id WHERE b.status IN ($in)") as $l) {
            $legs[$l['booking_id']][$l['leg_date']] = $l['status'];
        }

        $out = [];
        foreach ($rows as $r) {
            $start = new DateTimeImmutable($r['pickup_at']);
            foreach (self::windows($start, (int) $r['duration_minutes'], (float) ($r['hire_days'] ?? 0)) as [$s, $e]) {
                $legStatus = $legs[$r['booking_id']][$s->format('Y-m-d')] ?? null;
                if (in_array($legStatus, ['cancelled', 'no_show', 'completed'], true)) {
                    continue;
                }
                $out[] = ['booking_id' => (int) $r['booking_id'], 'driver_id' => $r['driver_id'] ? (int) $r['driver_id'] : null, 'type_code' => $r['type_code'], 'start' => $s, 'end' => $e];
            }
        }
        return $out;
    }

    /** D1, H11: is this pair on shift at the start, inside its shift limit and without a clash? */
    public function pairFree(array $pair, array $window, array $busy): bool
    {
        [$start, $end] = $window;
        $shift = ShiftCalendar::shiftContaining($pair, $start);
        if ($shift === null || $end > ShiftCalendar::latestEnd($pair, $shift)) {
            return false;
        }
        foreach ($busy as $b) {
            if ($b['driver_id'] === (int) $pair['driver_id'] && self::overlaps($start, $end, $b['start'], $b['end'])) {
                return false;
            }
        }
        return true;
    }

    private function countUnassigned(string $cabType, array $window, array $busy): int
    {
        $n = 0;
        foreach ($busy as $b) {
            if ($b['driver_id'] === null && $b['type_code'] === $cabType && self::overlaps($window[0], $window[1], $b['start'], $b['end'])) {
                $n++;
            }
        }
        return $n;
    }

    /** Two trips clash unless one ends (plus the 30-minute buffer) before the other starts. */
    public static function overlaps(DateTimeImmutable $s1, DateTimeImmutable $e1, DateTimeImmutable $s2, DateTimeImmutable $e2): bool
    {
        $buffer = '+' . self::BUFFER_MINUTES . ' minutes';
        return $s1 < $e2->modify($buffer) && $s2 < $e1->modify($buffer);
    }
}
