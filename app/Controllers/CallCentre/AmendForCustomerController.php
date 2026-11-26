<?php
declare(strict_types=1);

namespace App\Controllers\CallCentre;

use App\Adapters\RouteService;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Booking;
use App\Services\AmendmentService;
use App\Services\CallerVerification;

/**
 * US-38 Amend Booking for Customer (I7, I10, M5). Staff amend the booking of the caller identified
 * in this call under exactly the rules of US-37 and give a reason before it is saved.
 */
final class AmendForCustomerController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function form(string $ref): void
    {
        $b = $this->booking($ref);
        $terms = AmendmentService::terms($b, Clock::now());
        if (!$terms['allowed']) {
            Session::flash('error', $terms['message']);
            $this->redirect('/callcentre/bookings/' . $b['booking_ref']);
        }
        $this->view('callcentre/amend', [
            'title'  => 'Amend ' . $b['booking_ref'],
            'b'      => $b,
            'terms'  => $terms,
            'draft'  => ['form' => AmendmentService::inputFor($b)],
            'places' => RouteService::places(),
            'types'  => Database::all('SELECT * FROM vehicle_types ORDER BY seats'),
        ]);
    }

    public function review(string $ref): void
    {
        $b = $this->booking($ref);
        $in = $_POST;
        unset($in['_csrf']);
        $p = AmendmentService::preview($b, $in, Clock::now());
        if (!$p['ok']) {
            $this->back('/callcentre/bookings/' . $b['booking_ref'] . '/amend', $p['errors'], $_POST);
        }
        Session::set('amend_staff_' . $b['booking_ref'], $in);
        $this->redirect('/callcentre/bookings/' . $b['booking_ref'] . '/amend/review');
    }

    public function reviewPage(string $ref): void
    {
        $b = $this->booking($ref);
        $in = Session::get('amend_staff_' . $b['booking_ref']);
        if (!$in) {
            $this->redirect('/callcentre/bookings/' . $b['booking_ref'] . '/amend');
        }
        $p = AmendmentService::preview($b, $in, Clock::now());
        if (!$p['ok']) {
            $this->back('/callcentre/bookings/' . $b['booking_ref'] . '/amend', $p['errors'], $in);
        }
        $this->view('callcentre/amend_review', ['title' => 'Check the changes', 'b' => $b, 'p' => $p]);
    }

    public function confirm(string $ref): void
    {
        $b = $this->booking($ref);
        $in = Session::get('amend_staff_' . $b['booking_ref']);
        if (!$in) {
            $this->redirect('/callcentre/bookings/' . $b['booking_ref'] . '/amend');
        }
        $r = (new AmendmentService())->amendForStaff((int) $b['booking_id'], $in, (int) Auth::staffId(), (string) $this->input('reason', ''));
        if (!$r['ok']) {
            $this->back('/callcentre/bookings/' . $b['booking_ref'] . '/amend/review', $r['errors'] ?? ['reason' => $r['message']], $_POST);
        }
        Session::forget('amend_staff_' . $b['booking_ref']);
        Session::flash('success', $r['message']);
        $this->redirect('/callcentre/bookings/' . $b['booking_ref']);
    }

    /** Only a booking of the caller identified in this call (US-04, N5). */
    private function booking(string $ref): array
    {
        $call = CallerVerification::current();
        if (!$call) {
            Session::flash('error', 'Identify the caller before amending a booking.');
            $this->redirect('/callcentre');
        }
        $b = Booking::findByRef($ref);
        if (!$b || (int) $b['customer_id'] !== (int) $call['customer_id']) {
            Session::flash('error', 'No booking ' . strtoupper($ref) . ' for this caller.');
            $this->redirect('/callcentre/customers/' . $call['customer_id'] . '/bookings');
        }
        return $b;
    }
}
