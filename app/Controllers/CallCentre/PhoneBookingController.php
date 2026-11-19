<?php
declare(strict_types=1);

namespace App\Controllers\CallCentre;

use App\Adapters\RouteService;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Customer;
use App\Services\BalanceService;
use App\Services\BookingService;
use App\Services\CallerVerification;
use App\Services\PaymentLinkService;
use App\Services\PaymentPolicy;
use App\Services\QuoteService;

/**
 * US-08 Book Ride for Customer (A4, B3, B6, B7, B8, F9, I9). Staff book for an identified
 * caller with the same journey rules as the online booking (US-11, US-12), but without the
 * 15% online discount (B6). All messages for the booking go by SMS (B3).
 */
final class PhoneBookingController extends Controller
{
    protected string $layout = 'layouts/staff';
    private const DRAFT = 'cc_draft';

    public function form(): void
    {
        $call = $this->call();
        if ($message = BalanceService::blockMessage((int) $call['customer_id'], true)) {
            Session::flash('error', $message);
            $this->redirect('/callcentre/customers/' . (int) $call['customer_id']);
        }
        $this->view('callcentre/book_form', [
            'title'    => 'Book a ride',
            'customer' => Customer::find((int) $call['customer_id']),
            'places'   => RouteService::places(),
            'types'    => Database::all('SELECT * FROM vehicle_types ORDER BY seats'),
            'draft'    => Session::get(self::DRAFT),
        ]);
    }

    public function quote(): void
    {
        $this->call();
        $result = (new QuoteService())->build($_POST, false, Clock::now());
        if ($result['errors']) {
            $this->back('/callcentre/book', $result['errors'], $_POST);
        }
        $in = $_POST;
        unset($in['_csrf']);
        Session::set(self::DRAFT, $result['draft'] + ['form' => $in, 'check' => ['availability' => $result['availability'], 'alternatives' => $result['alternatives']]]);
        $this->redirect('/callcentre/book/review');
    }

    /** B8: staff read the price and availability to the caller before confirming. */
    public function review(): void
    {
        $call = $this->call();
        $draft = Session::get(self::DRAFT);
        if (!$draft) {
            $this->redirect('/callcentre/book');
        }
        $this->view('callcentre/book_review', [
            'title'    => 'Confirm with the caller',
            'customer' => Customer::find((int) $call['customer_id']),
            'draft'    => $draft,
            'check'    => $draft['check'],
            'payment'  => PaymentPolicy::forStaffBooking((int) $call['customer_id']),
        ]);
    }

    public function confirm(): void
    {
        $call = $this->call();
        $draft = Session::get(self::DRAFT);
        if (!$draft) {
            $this->redirect('/callcentre/book');
        }
        $payment = PaymentPolicy::forStaffBooking((int) $call['customer_id']);
        $option = (string) $this->input('payment_option', '');
        if (!in_array($option, $payment['options'], true)) {
            $this->back('/callcentre/book/review', ['payment_option' => $payment['options'] ? 'Choose how the customer will pay.' : $payment['message']]);
        }
        $this->confirmWith($draft, $call, $option);
    }

    /** Pay the driver books now; a payment link books only once the caller has paid (US-21). */
    protected function confirmWith(array $draft, array $call, string $option): void
    {
        if ($option === 'link') {
            $snapshot = $draft;
            unset($snapshot['form'], $snapshot['check']);
            $id = PaymentLinkService::sendForBooking($snapshot, (int) $call['customer_id'], $call['channel'], (int) Auth::staffId(), PaymentLinkController::baseUrl());
            Session::forget(self::DRAFT);
            Session::flash('info', 'Payment link sent by SMS. The booking is made when the customer pays.');
            $this->redirect("/callcentre/links/$id");
        }
        $r = (new BookingService())->create($draft, (int) $call['customer_id'], [
            'channel'        => $call['channel'],
            'staff_id'       => Auth::staffId(),
            'notify_channel' => 'sms',
            'payment_option' => 'pay_driver',
        ]);
        if (!$r['ok']) {
            Session::flash('error', $r['message']);
            $this->redirect('/callcentre/book');
        }
        Session::forget(self::DRAFT);
        Session::flash('success', 'Booking ' . $r['booking_ref'] . ' confirmed. The confirmation was sent by SMS.');
        $this->redirect('/callcentre/bookings/' . $r['booking_ref']);
    }

    /** The open call; booking is only possible for an identified or newly created customer. */
    protected function call(): array
    {
        $call = CallerVerification::current();
        if (!$call) {
            Session::flash('error', 'Identify the caller or create their profile first.');
            $this->redirect('/callcentre');
        }
        return $call;
    }
}
