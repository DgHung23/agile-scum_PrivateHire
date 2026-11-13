<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Booking;
use App\Services\AssignmentService;
use App\Services\DispatchQueue;

/** US-28 Assign Driver & Vehicle and US-29 Reassign Driver. */
final class AssignController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function form(string $id): void
    {
        $booking = Booking::find((int) $id);
        if (!$booking) {
            $this->notFound();
        }
        $this->view('control/assign', [
            'title'      => 'Assign driver',
            'b'          => $booking,
            'deadline'   => DispatchQueue::deadline($booking, Clock::now()),
            'candidates' => (new AssignmentService())->candidates($booking),
        ]);
    }

    public function assign(string $id): void
    {
        $driverId = (int) $this->input('driver_id', 0);
        if (!$driverId) {
            $this->back("/control/bookings/$id/assign", ['driver_id' => 'Choose a driver.']);
        }
        $current = Booking::find((int) $id);
        $reason = trim((string) $this->input('reason', ''));
        if ($current && $current['driver_id']) {
            // US-29: a reassignment needs a reason (M5).
            if ($reason === '') {
                $this->back("/control/bookings/$id/assign", ['reason' => 'Give the reason for the reassignment.'], $_POST);
            }
            $cabActive = Database::value("SELECT 1 FROM vehicles WHERE vehicle_id = ? AND status = 'active'", [$current['vehicle_id']]);
            if ((int) $current['driver_id'] === $driverId && $cabActive) {
                $this->back("/control/bookings/$id/assign", ['driver_id' => 'Choose a different driver.'], $_POST);
            }
        }
        $r = (new AssignmentService())->assign((int) $id, $driverId, Auth::staffId(), $current['driver_id'] ? 'driver_reassigned' : 'driver_assigned', $reason ?: null);
        if (!$r['ok']) {
            Session::flash('error', $r['message']);
            $this->redirect("/control/bookings/$id/assign");
        }
        $b = Booking::find((int) $id);
        Session::flash('success', $b['booking_ref'] . ': ' . $r['message']);
        $this->redirect($current['driver_id'] ? '/control/alerts' : '/control/queue');
    }

    /** US-29: assigned trips whose driver can no longer take them. */
    public function alerts(): void
    {
        $this->view('control/alerts', [
            'title'   => 'Reassign alerts',
            'alerts'  => \App\Services\ReassignAlerts::all(Clock::now()),
            'refresh' => 60,
        ]);
    }
}
