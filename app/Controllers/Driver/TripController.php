<?php
declare(strict_types=1);

namespace App\Controllers\Driver;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Services\ShiftCalendar;

/**
 * US-32 View Assigned Trips (H5, H11, N5). Drivers only see their own trips; there is no way to
 * pick, accept or refuse a trip and no on/off switch (H5).
 */
final class TripController extends Controller
{
    protected string $layout = 'layouts/driver';

    public function index(): void
    {
        $driverId = (int) Auth::staff()['driver_id'];
        $driver = Database::one(
            'SELECT d.*, v.registration_no, v.make, v.model, v.colour FROM drivers d LEFT JOIN vehicles v ON v.vehicle_id = d.fixed_vehicle_id WHERE d.driver_id = ?',
            [$driverId]
        );
        $now = Clock::now();
        $trips = Database::all(
            "SELECT b.*, c.full_name AS customer_name
               FROM bookings b JOIN customers c ON c.customer_id = b.customer_id
              WHERE b.driver_id = ?
                AND (b.status IN ('driver_assigned', 'en_route', 'arrived', 'on_board')
                     OR (b.status IN ('completed', 'no_show') AND DATE(COALESCE(b.completed_at, b.no_show_at)) = ?))
              ORDER BY b.status IN ('completed', 'no_show'), b.pickup_at",
            [$driverId, $now->format('Y-m-d')]
        );
        $today = $upcoming = $done = [];
        foreach ($trips as $t) {
            if (in_array($t['status'], ['completed', 'no_show'], true)) {
                $done[] = $t;
            } elseif (substr($t['pickup_at'], 0, 10) <= $now->format('Y-m-d') || $t['status'] !== 'driver_assigned') {
                $today[] = $t;
            } else {
                $upcoming[] = $t;
            }
        }

        // H11: the next 7 days of the fixed schedule, shown even when off shift.
        $schedule = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $now->setTime(0, 0)->modify("+$i day");
            $schedule[] = [
                'date' => $day,
                'off'  => (int) $day->format('N') === (int) $driver['weekly_day_off'],
            ];
        }

        $this->view('driver/index', [
            'title'    => 'My trips',
            'driver'   => $driver,
            'status'   => ShiftCalendar::status($driver, $now),
            'today'    => $today,
            'upcoming' => $upcoming,
            'done'     => $done,
            'schedule' => $schedule,
        ]);
    }

    public function show(string $id): void
    {
        $trip = $this->ownTrip((int) $id);
        $this->view('driver/trip', ['title' => 'Trip ' . $trip['booking_ref'], 't' => $trip, 'now' => Clock::now()]);
    }

    /** N5: a driver can only open a trip assigned to them; customer details only for those. */
    protected function ownTrip(int $id): array
    {
        $trip = Database::one(
            'SELECT b.*, c.full_name AS customer_name, c.mobile AS customer_mobile, t.name AS cab_name
               FROM bookings b
               JOIN customers c ON c.customer_id = b.customer_id
               JOIN vehicle_types t ON t.type_code = b.type_code
              WHERE b.booking_id = ? AND b.driver_id = ?',
            [$id, (int) Auth::staff()['driver_id']]
        );
        if (!$trip) {
            $this->notFound();
        }
        return $trip;
    }
}
