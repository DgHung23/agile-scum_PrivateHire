<?php
declare(strict_types=1);

namespace App\Controllers\CallCentre;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Booking;
use App\Services\CallerVerification;
use App\Services\CancellationService;

/**
 * US-39 Cancel for Customer (I10, I1 to I6). Staff cancel for an identified caller under exactly
 * the same rules as the customer, read the cost to the caller and give a reason. Fees cannot be
 * waived (W-04).
 */
final class CancelForCustomerController extends Controller
{
    protected string $layout = 'layouts/staff';

    public const REASONS = [
        'Customer no longer needs the ride',
        'Customer changed plans (date or time)',
        'Customer booked by mistake',
        'Driver late',
        'Other',
    ];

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
        $this->view('callcentre/cancel', [
            'title'   => 'Cancel ' . $b['booking_ref'],
            'b'       => $b,
            'terms'   => CancellationService::terms($b, $now),
            'legs'    => $legs,
            'reasons' => self::REASONS,
        ]);
    }

    public function cancel(string $ref): void
    {
        $b = $this->booking($ref);
        $reason = trim((string) $this->input('reason', ''));
        $detail = trim((string) $this->input('detail', ''));
        if (!in_array($reason, self::REASONS, true) || ($reason === 'Other' && $detail === '')) {
            $this->back('/callcentre/bookings/' . $b['booking_ref'] . '/cancel', ['reason' => 'Give the reason for the cancellation (I10).'], $_POST);
        }
        $full = $detail !== '' ? "$reason: $detail" : $reason;
        $legId = (int) $this->input('leg_id', 0) ?: null;
        $r = (new CancellationService())->cancel((int) $b['booking_id'], 'staff', Auth::staffId(), $full, $legId);
        Session::flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect('/callcentre/bookings/' . $b['booking_ref'] . ($r['ok'] ? '' : '/cancel'));
    }

    /** Only a booking of the caller identified in this call (US-04, N5). */
    private function booking(string $ref): array
    {
        $call = CallerVerification::current();
        if (!$call) {
            Session::flash('error', 'Identify the caller before cancelling a booking.');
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
