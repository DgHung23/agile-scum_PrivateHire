<?php
declare(strict_types=1);

namespace App\Controllers\CallCentre;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Customer;
use App\Services\BalanceService;
use App\Services\CallerVerification;
use App\Services\OtpService;

/** US-04 Identify Caller (B1, B2, B7, N2). */
final class CallerController extends Controller
{
    protected string $layout = 'layouts/staff';

    /** B1: search by mobile number. Quotes and availability need no verification (B2). */
    public function search(): void
    {
        $mobile = (string) $this->input('mobile', '');
        $channel = $this->input('channel', 'phone') === 'walk_in' ? 'walk_in' : 'phone';
        $customer = null;
        $searched = $mobile !== '';
        if ($searched) {
            $customer = Customer::findByMobile($mobile);
            Audit::log('caller_search', 'customer', $customer['customer_id'] ?? null, null, ['found' => (bool) $customer]);
        }
        $this->view('callcentre/search', [
            'title'    => 'Identify caller',
            'mobile'   => $mobile,
            'channel'  => $channel,
            'searched' => $searched,
            'customer' => $customer,
            'current'  => CallerVerification::current(),
        ]);
    }

    public function verifyForm(string $id): void
    {
        $customer = Customer::find((int) $id);
        if (!$customer) {
            $this->notFound();
        }
        $this->view('callcentre/verify', [
            'title'    => 'Verify caller',
            'customer' => $customer,
            'channel'  => (string) $this->input('channel', 'phone'),
            'otpSent'  => Session::get('cc_otp_for') === (int) $id,
        ]);
    }

    /** B2: three questions; 2 of 3 opens the profile (name and address when there are no trips). */
    public function verify(string $id): void
    {
        $customer = Customer::find((int) $id);
        if (!$customer) {
            $this->notFound();
        }
        $channel = (string) $this->input('channel', 'phone');
        $r = CallerVerification::check($customer, $_POST);
        Audit::log('caller_verification', 'customer', (int) $id, null, ['passed' => $r['passed'], 'score' => $r['score']]);
        if (!$r['passed']) {
            Session::flash('error', 'The answers do not match (' . $r['score'] . ' of 3 correct' . ($r['has_trips'] ? '' : '; no trips yet, so name and address must both match') . '). Do not give any account details. You can send a code to the registered mobile.');
            $this->redirect("/callcentre/customers/$id/verify?channel=$channel");
        }
        CallerVerification::open((int) $id, $channel, 'questions');
        Session::flash('success', 'Caller verified. The profile is open for this call.');
        $this->redirect("/callcentre/customers/$id");
    }

    /** B2, N2: if the questions fail, an OTP to the registered mobile can open the profile. */
    public function sendOtp(string $id): void
    {
        $customer = Customer::find((int) $id);
        if (!$customer) {
            $this->notFound();
        }
        $channel = (string) $this->input('channel', 'phone');
        $sent = (new OtpService())->send($customer['mobile'], 'caller_verify', ['customer_id' => $customer['customer_id']]);
        if ($sent['ok']) {
            Session::set('cc_otp_for', (int) $id);
        }
        Session::flash($sent['ok'] ? 'info' : 'error', $sent['ok'] ? 'A code was sent to the registered mobile. Ask the caller to read it out.' : $sent['message']);
        $this->redirect("/callcentre/customers/$id/verify?channel=$channel");
    }

    public function checkOtp(string $id): void
    {
        $customer = Customer::find((int) $id);
        if (!$customer) {
            $this->notFound();
        }
        $channel = (string) $this->input('channel', 'phone');
        $r = (new OtpService())->verify($customer['mobile'], 'caller_verify', (string) $this->input('code', ''));
        Audit::log('caller_otp', 'customer', (int) $id, null, ['passed' => $r['ok']]);
        if (!$r['ok']) {
            // A wrong code keeps the profile closed, so staff cannot book for this caller.
            $this->back("/callcentre/customers/$id/verify?channel=$channel", ['code' => $r['message']]);
        }
        Session::forget('cc_otp_for');
        CallerVerification::open((int) $id, $channel, 'otp');
        Session::flash('success', 'Code correct. The profile is open for this call.');
        $this->redirect("/callcentre/customers/$id");
    }

    /** The open profile. Next: find a booking (US-05) or book a ride (US-08). */
    public function profile(string $id): void
    {
        if (!CallerVerification::isOpen((int) $id)) {
            Session::flash('error', 'Verify the caller first.');
            $this->redirect("/callcentre/customers/$id/verify");
        }
        $customer = Customer::find((int) $id);
        $stats = Database::one(
            "SELECT COUNT(*) AS trips, MAX(CASE WHEN status = 'completed' THEN pickup_at END) AS last_trip,
                    SUM(status IN ('confirmed', 'driver_assigned', 'en_route', 'arrived', 'on_board')) AS upcoming
               FROM bookings WHERE customer_id = ?",
            [(int) $id]
        );
        $this->view('callcentre/profile', [
            'title'    => $customer['full_name'],
            'customer' => $customer,
            'stats'    => $stats,
            'call'     => CallerVerification::current(),
            'owed'     => BalanceService::owed((int) $id),
            'incidents' => \App\Services\IncidentHandling::forCustomer((int) $id),
        ]);
    }

    public function endCall(): void
    {
        CallerVerification::end();
        Session::flash('success', 'Call ended. The profile is closed.');
        $this->redirect('/callcentre');
    }
}
