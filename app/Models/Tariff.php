<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/**
 * Tariff values (E9). The formula is fixed in FareCalculator; the figures live in the tariffs table.
 * A booking keeps the tariff_id that applied when it was made.
 */
final class Tariff
{
    public static function current(): array
    {
        $row = Database::one('SELECT * FROM tariffs WHERE effective_from <= ? ORDER BY effective_from DESC, tariff_id DESC LIMIT 1', [Clock::sql()]);
        if (!$row) {
            throw new \RuntimeException('No tariff has been loaded. Run database/install.php.');
        }
        return self::normalise($row);
    }

    public static function find(int $id): array
    {
        return self::normalise(Database::one('SELECT * FROM tariffs WHERE tariff_id = ?', [$id]));
    }

    /** Convert a tariffs row to pence and whole-percent factors used by FareCalculator. */
    public static function normalise(array $row): array
    {
        return [
            'tariff_id'               => (int) ($row['tariff_id'] ?? 0),
            'first_tier_miles'        => (int) $row['first_tier_miles'],
            'first_tier_rate'         => Money::toPence($row['first_tier_rate']),
            'second_tier_rate'        => Money::toPence($row['second_tier_rate']),
            'airport_fee'             => Money::toPence($row['airport_fee']),
            'meet_greet_fee'          => Money::toPence($row['meet_greet_fee']),
            'day_rate'                => Money::toPence($row['day_rate']),
            'half_day_rate'           => Money::toPence($row['half_day_rate']),
            'day_included_miles'      => (int) $row['day_included_miles'],
            'half_day_included_miles' => (int) $row['half_day_included_miles'],
            'excess_mile_rate'        => Money::toPence($row['excess_mile_rate']),
            'overnight_driver_fee'    => Money::toPence($row['overnight_driver_fee']),
            'overtime_hour_rate'      => Money::toPence($row['overtime_hour_rate']),
            'factors'                 => [
                'SALOON'  => (int) round((float) $row['saloon_factor'] * 100),
                'MPV'     => (int) round((float) $row['mpv_factor'] * 100),
                'MINIBUS' => (int) round((float) $row['minibus_factor'] * 100),
            ],
            'online_discount_pct'     => (int) round((float) $row['online_discount_pct']),
            'minimum_fare'            => Money::toPence($row['minimum_fare']),
            'waiting_fee_15m'         => Money::toPence($row['waiting_fee_15m']),
            'cancel_fee'              => Money::toPence($row['cancel_fee']),
        ];
    }

    /** Tariff v1 values, used by unit tests so they do not need the database. */
    public static function v1(): array
    {
        return self::normalise([
            'tariff_id' => 1, 'first_tier_miles' => 10, 'first_tier_rate' => '3.00', 'second_tier_rate' => '2.50',
            'airport_fee' => '10.00', 'meet_greet_fee' => '15.00', 'day_rate' => '250.00', 'half_day_rate' => '140.00',
            'day_included_miles' => 100, 'half_day_included_miles' => 50, 'excess_mile_rate' => '1.50',
            'overnight_driver_fee' => '160.00', 'overtime_hour_rate' => '30.00', 'saloon_factor' => '1.00',
            'mpv_factor' => '1.30', 'minibus_factor' => '1.50', 'online_discount_pct' => '15.00',
            'minimum_fare' => '8.00', 'waiting_fee_15m' => '10.00', 'cancel_fee' => '5.00',
        ]);
    }
}
