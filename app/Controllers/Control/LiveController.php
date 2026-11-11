<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Adapters\GpsService;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use DateTimeImmutable;

/** US-30 Track Live Trips: every trip on the road, with its status and GPS position. */
final class LiveController extends Controller
{
    protected string $layout = 'layouts/staff';

    public const LATE_MINUTES = 10;

    public function index(): void
    {
        $now = Clock::now();
        $rows = Database::all(
            "SELECT b.*, d.full_name AS driver_name, d.phone AS driver_phone, v.registration_no,
                    c.full_name AS customer_name, c.mobile AS customer_mobile
               FROM bookings b
               JOIN drivers d ON d.driver_id = b.driver_id
               JOIN vehicles v ON v.vehicle_id = b.vehicle_id
               JOIN customers c ON c.customer_id = b.customer_id
              WHERE b.status IN ('en_route', 'arrived', 'on_board')
              ORDER BY b.pickup_at"
        );
        foreach ($rows as &$r) {
            $r['gps'] = GpsService::position($r, $now);
            $r['late_minutes'] = self::lateMinutes($r, $now);
        }
        $this->view('control/live', ['title' => 'Live trips', 'rows' => $rows, 'now' => $now, 'refresh' => 30]);
    }

    /**
     * I6: a driver still on the way more than 10 minutes after the booked time (advance) or the
     * estimated time (ASAP) is late.
     */
    public static function lateMinutes(array $b, DateTimeImmutable $now): int
    {
        if ($b['status'] !== 'en_route') {
            return 0;
        }
        $due = new DateTimeImmutable($b['booking_type'] === 'asap' && $b['estimated_arrival_at'] ? $b['estimated_arrival_at'] : $b['pickup_at']);
        $late = (int) floor(($now->getTimestamp() - $due->getTimestamp()) / 60);
        return $late > self::LATE_MINUTES ? $late : 0;
    }
}
