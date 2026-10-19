<?php
declare(strict_types=1);

namespace App\Core;

/** Money helpers. The code works in whole pence; a half penny is rounded up (rule E, NFR-06). */
final class Money
{
    /** Pounds from the database (DECIMAL) to pence. */
    public static function toPence($pounds): int
    {
        return (int) round(((float) $pounds) * 100);
    }

    /** Pence to a DECIMAL(8,2) string for the database. */
    public static function toDecimal(int $pence): string
    {
        return number_format($pence / 100, 2, '.', '');
    }

    /** Integer division rounded half up, for non-negative numbers. */
    public static function divRound(int $numerator, int $denominator): int
    {
        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    /** Multiply pence by a percentage (e.g. 130 for x1.3, 85 for -15%), rounded half up. */
    public static function percent(int $pence, int $percent): int
    {
        return self::divRound($pence * $percent, 100);
    }
}
