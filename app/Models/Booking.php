<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Booking
{
    public const STATUS_LABELS = [
        'confirmed'       => 'Confirmed',
        'driver_assigned' => 'Driver assigned',
        'en_route'        => 'Driver on the way',
        'arrived'         => 'Driver arrived',
        'on_board'        => 'On board',
        'completed'       => 'Completed',
        'cancelled'       => 'Cancelled',
        'no_show'         => 'No-show',
    ];

    public const SERVICE_LABELS = [
        'local'         => 'Local',
        'long_distance' => 'Long distance',
        'airport'       => 'Airport transfer',
        'hotel'         => 'Hotel transfer',
        'daily_hire'    => 'Daily hire',
    ];

    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT b.*, t.name AS cab_name FROM bookings b JOIN vehicle_types t ON t.type_code = b.type_code WHERE b.booking_id = ?',
            [$id]
        );
    }

    /** A customer may only open their own bookings (N5). */
    public static function findForCustomer(string $ref, int $customerId): ?array
    {
        return Database::one(
            'SELECT b.*, t.name AS cab_name FROM bookings b JOIN vehicle_types t ON t.type_code = b.type_code
              WHERE b.booking_ref = ? AND b.customer_id = ?',
            [strtoupper($ref), $customerId]
        );
    }

    public static function findByRef(string $ref): ?array
    {
        return Database::one(
            'SELECT b.*, t.name AS cab_name FROM bookings b JOIN vehicle_types t ON t.type_code = b.type_code WHERE b.booking_ref = ?',
            [strtoupper(trim($ref))]
        );
    }

    /** Short reference read out on the phone: PH + 6 letters/digits without 0, O, 1, I. */
    public static function newReference(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $ref = 'PH';
            for ($i = 0; $i < 6; $i++) {
                $ref .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (Database::value('SELECT 1 FROM bookings WHERE booking_ref = ?', [$ref]));
        return $ref;
    }

    public static function serviceLabel(array $b): string
    {
        return self::SERVICE_LABELS[$b['service_type']] ?? $b['service_type'];
    }
}
