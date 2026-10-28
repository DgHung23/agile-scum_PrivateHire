<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;

/**
 * US-27 View Dispatch Queue (H1, H3): Confirmed bookings waiting for a driver.
 */
final class DispatchQueue
{
    public const PRIORITY_WINDOW_MINUTES = 15;
    public const ASSIGN_HOURS_BEFORE = 24;

    public static function waiting(DateTimeImmutable $now): array
    {
        $rows = Database::all(
            "SELECT b.*, t.name AS cab_name, c.full_name AS customer_name
               FROM bookings b
               JOIN vehicle_types t ON t.type_code = b.type_code
               JOIN customers c ON c.customer_id = b.customer_id
              WHERE b.status = 'confirmed' AND b.driver_id IS NULL
              ORDER BY b.pickup_at, b.booking_id"
        );
        $rows = self::order($rows);
        foreach ($rows as &$r) {
            $r['deadline'] = self::deadline($r, $now);
        }
        return $rows;
    }

    /**
     * H1: by pickup time; when two pickups are no more than 15 minutes apart the online booking
     * comes first. Rows arrive sorted by pickup time; neighbours are swapped until stable.
     */
    public static function order(array $rows): array
    {
        $n = count($rows);
        for ($pass = 0; $pass < $n; $pass++) {
            $swapped = false;
            for ($i = 0; $i < $n - 1; $i++) {
                $a = $rows[$i];
                $b = $rows[$i + 1];
                $gap = abs(strtotime($b['pickup_at']) - strtotime($a['pickup_at'])) / 60;
                if ($gap <= self::PRIORITY_WINDOW_MINUTES && $a['channel'] !== 'online' && $b['channel'] === 'online') {
                    $rows[$i] = $b;
                    $rows[$i + 1] = $a;
                    $swapped = true;
                }
            }
            if (!$swapped) {
                break;
            }
        }
        return $rows;
    }

    /**
     * H3: an advance booking is assigned at the latest 24 hours before pickup; a booking made
     * within 24 hours, or ASAP, is assigned at once.
     *
     * @return array{label:string, class:string, due:DateTimeImmutable}
     */
    public static function deadline(array $b, DateTimeImmutable $now): array
    {
        $pickup = new DateTimeImmutable($b['pickup_at']);
        $created = new DateTimeImmutable($b['created_at']);
        $due = $pickup->modify('-' . self::ASSIGN_HOURS_BEFORE . ' hours');
        if ($b['booking_type'] === 'asap' || $due <= $created) {
            return ['label' => 'Assign now', 'class' => 'err', 'due' => $created];
        }
        if ($now >= $due) {
            return ['label' => 'Overdue since ' . $due->format('D H:i'), 'class' => 'err', 'due' => $due];
        }
        $hoursLeft = ($due->getTimestamp() - $now->getTimestamp()) / 3600;
        return [
            'label' => 'Assign by ' . $due->format('D j M H:i'),
            'class' => $hoursLeft <= 2 ? 'warn' : 'info',
            'due'   => $due,
        ];
    }
}
