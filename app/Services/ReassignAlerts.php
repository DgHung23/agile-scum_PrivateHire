<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;

/**
 * US-29 Reassign Driver: Control Centre is alerted when an assigned driver can no longer take a
 * trip – a day off or shift change, a flight delay that moves the pickup past the shift, a cab
 * put into Maintenance or a driver Stopped after assignment (H3, H11, C6, I7). The assigned
 * driver is checked again with the same rules as US-28.
 */
final class ReassignAlerts
{
    /** @return list<array{booking:array, reason:string}> */
    public static function all(DateTimeImmutable $now): array
    {
        $bookings = Database::all(
            "SELECT b.*, t.name AS cab_name, d.full_name AS driver_name
               FROM bookings b
               JOIN vehicle_types t ON t.type_code = b.type_code
               JOIN drivers d ON d.driver_id = b.driver_id
              WHERE b.status = 'driver_assigned' AND b.pickup_at >= ?
              ORDER BY b.pickup_at",
            [$now->modify('-1 hour')->format('Y-m-d H:i:s')]
        );
        $svc = new AssignmentService();
        $alerts = [];
        foreach ($bookings as $b) {
            foreach ($svc->candidates($b) as $c) {
                if ((int) $c['driver']['driver_id'] !== (int) $b['driver_id']) {
                    continue;
                }
                if (!$c['eligible']) {
                    $alerts[] = ['booking' => $b, 'reason' => $c['reason']];
                } elseif ((int) $c['vehicle']['vehicle_id'] !== (int) $b['vehicle_id']) {
                    // M2: the booked cab went into Maintenance; the driver can take a reserve cab.
                    $alerts[] = ['booking' => $b, 'reason' => 'Cab in Maintenance: reserve cab ' . $c['vehicle']['registration_no'] . ' is free'];
                }
            }
            if (!Database::value("SELECT 1 FROM drivers WHERE driver_id = ? AND status = 'working'", [$b['driver_id']])) {
                // Stopped drivers are not candidates at all (M2).
                $alerts[] = ['booking' => $b, 'reason' => 'The driver is Stopped'];
            }
        }
        return $alerts;
    }

}
