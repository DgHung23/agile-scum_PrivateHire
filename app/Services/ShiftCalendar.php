<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * H11 driver schedule: three fixed shifts (morning 06-14, afternoon 14-22, night 22-06),
 * six days a week with one weekly day off. A night shift belongs to the date it starts.
 */
final class ShiftCalendar
{
    public const SHIFTS = [
        'morning'   => ['06:00', '14:00', 'Morning 06:00–14:00'],
        'afternoon' => ['14:00', '22:00', 'Afternoon 14:00–22:00'],
        'night'     => ['22:00', '06:00', 'Night 22:00–06:00'],
    ];

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** Hours an opted-out driver may finish a trip after the shift ends (H2, H11). */
    public const OVERRUN_HOURS = 5;

    /**
     * The shift of this driver that contains $at, or null when the driver is off shift or it is
     * their day off.
     *
     * @return array{start:DateTimeImmutable, end:DateTimeImmutable}|null
     */
    public static function shiftContaining(array $driver, DateTimeImmutable $at): ?array
    {
        [$from, $to] = self::SHIFTS[$driver['fixed_shift']];
        $day = $at->setTime(0, 0);
        $candidates = [$day];
        if ($driver['fixed_shift'] === 'night') {
            $candidates[] = $day->modify('-1 day');
        }
        foreach ($candidates as $date) {
            $start = self::at($date, $from);
            $end = self::at($date, $to);
            if ($end <= $start) {
                $end = $end->modify('+1 day');
            }
            if ($at >= $start && $at < $end) {
                if ((int) $start->format('N') === (int) $driver['weekly_day_off']) {
                    return null;
                }
                return ['start' => $start, 'end' => $end];
            }
        }
        return null;
    }

    /** Latest time a trip of this driver may end inside the given shift (H2, H11). */
    public static function latestEnd(array $driver, array $shift): DateTimeImmutable
    {
        return !empty($driver['has_opt_out'])
            ? $shift['end']->modify('+' . self::OVERRUN_HOURS . ' hours')
            : $shift['end'];
    }

    /** On shift / Off shift / Day off, worked out from the schedule (H11). */
    public static function status(array $driver, DateTimeImmutable $at): string
    {
        if (self::shiftContaining($driver, $at)) {
            return 'On shift';
        }
        return (int) $at->format('N') === (int) $driver['weekly_day_off'] ? 'Day off' : 'Off shift';
    }

    public static function label(string $shift): string
    {
        return self::SHIFTS[$shift][2] ?? $shift;
    }

    private static function at(DateTimeImmutable $date, string $hm): DateTimeImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $hm));
        return $date->setTime($h, $m);
    }
}
