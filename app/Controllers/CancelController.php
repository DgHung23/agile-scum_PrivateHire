<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Booking;
use App\Services\CancellationService;

/** US-35 Cancel Booking: the customer sees the cost now and confirms (I1 to I6, I12, I13). */
final class CancelController extends Controller
{
    public function form(string $ref): void
    {
        $b = $this->booking($ref);
        $now = Clock::now();
        $legs = [];
        if ($b['service_type'] === 'daily_hire' && $b['daily_hire_type'] === 'london') {
            foreach (Database::all('SELECT * FROM booking_legs WHERE booking_id = ? ORDER BY day_number', [$b['booking_id']]) as $leg) {
                $legs[] = ['leg' => $leg, 'terms' => CancellationService::terms($b, $now, $leg)];
            }
        }
        $this->view('customer/cancel', [
            'title' => 'Cancel booking ' . $b['booking_ref'],
            'b'     => $b,
            'terms' => CancellationService::terms($b, $now),
            'legs'  => $legs,
        ]);
    }

    public function cancel(string $ref): void
    {
        $b = $this->booking($ref);
        $legId = (int) $this->input('leg_id', 0) ?: null;
        $r = (new CancellationService())->cancel((int) $b['booking_id'], 'customer', null, null, $legId);
        Session::flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect('/my/bookings/' . $b['booking_ref'] . ($r['ok'] ? '' : '/cancel'));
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
