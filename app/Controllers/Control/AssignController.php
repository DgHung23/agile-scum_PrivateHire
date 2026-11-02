<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Session;
use App\Models\Booking;
use App\Services\AssignmentService;
use App\Services\DispatchQueue;

/** US-28 Assign Driver & Vehicle. */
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
        $r = (new AssignmentService())->assign((int) $id, $driverId, Auth::staffId());
        if (!$r['ok']) {
            Session::flash('error', $r['message']);
            $this->redirect("/control/bookings/$id/assign");
        }
        $b = Booking::find((int) $id);
        Session::flash('success', $b['booking_ref'] . ': ' . $r['message']);
        $this->redirect('/control/queue');
    }
}
