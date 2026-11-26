<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Adapters\RouteService;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Booking;
use App\Services\AmendmentService;

/** US-37 Amend Booking: change the same booking, see the new price, then confirm (I7, I4, E9, F8). */
final class AmendController extends Controller
{
    public function form(string $ref): void
    {
        $b = $this->booking($ref);
        $terms = AmendmentService::terms($b, Clock::now());
        if (!$terms['allowed']) {
            Session::flash('error', $terms['message']);
            $this->redirect('/my/bookings/' . $b['booking_ref']);
        }
        $this->view('customer/amend', [
            'title'  => 'Amend booking ' . $b['booking_ref'],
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
            $this->back('/my/bookings/' . $b['booking_ref'] . '/amend', $p['errors'], $_POST);
        }
        Session::set('amend_' . $b['booking_ref'], $in);
        $this->redirect('/my/bookings/' . $b['booking_ref'] . '/amend/review');
    }

    public function reviewPage(string $ref): void
    {
        $b = $this->booking($ref);
        $in = Session::get('amend_' . $b['booking_ref']);
        if (!$in) {
            $this->redirect('/my/bookings/' . $b['booking_ref'] . '/amend');
        }
        $p = AmendmentService::preview($b, $in, Clock::now());
        if (!$p['ok']) {
            $this->back('/my/bookings/' . $b['booking_ref'] . '/amend', $p['errors'], $in);
        }
        $this->view('customer/amend_review', ['title' => 'Check your changes', 'b' => $b, 'p' => $p]);
    }

    public function confirm(string $ref): void
    {
        $b = $this->booking($ref);
        $in = Session::get('amend_' . $b['booking_ref']);
        if (!$in) {
            $this->redirect('/my/bookings/' . $b['booking_ref'] . '/amend');
        }
        $r = (new AmendmentService())->amend((int) $b['booking_id'], $in, 'customer');
        if (!$r['ok']) {
            Session::flash('error', $r['message']);
            $this->redirect('/my/bookings/' . $b['booking_ref'] . '/amend');
        }
        Session::forget('amend_' . $b['booking_ref']);
        Session::flash('success', $r['message']);
        $this->redirect('/my/bookings/' . $b['booking_ref']);
    }

    private function booking(string $ref): array
    {
        $b = Booking::findForCustomer($ref, (int) Auth::customerId());
        if (!$b) {
            $this->notFound();
        }
        return $b;
    }
}
