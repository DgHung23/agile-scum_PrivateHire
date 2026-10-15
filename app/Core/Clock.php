<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * The only source of "now" for business rules. In the prototype a tester can move the clock
 * forward (Dev tools) to demonstrate time rules such as the 60-minute start window (H9),
 * the 5-minute grace period (I12) or the waiting fee (H7). Tests can fix the time.
 */
final class Clock
{
    private static ?DateTimeImmutable $fixed = null;

    public static function now(): DateTimeImmutable
    {
        if (self::$fixed !== null) {
            return self::$fixed;
        }
        $offset = (int) Settings::get('clock_offset_minutes', '0');
        $now = new DateTimeImmutable('now');
        return $offset === 0 ? $now : $now->modify(sprintf('%+d minutes', $offset));
    }

    public static function sql(): string
    {
        return self::now()->format('Y-m-d H:i:s');
    }

    public static function offsetMinutes(): int
    {
        return (int) Settings::get('clock_offset_minutes', '0');
    }

    /** For tests only. */
    public static function setFixed(?DateTimeImmutable $at): void
    {
        self::$fixed = $at;
    }
}
