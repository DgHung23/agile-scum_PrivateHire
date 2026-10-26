<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Models\Booking;
use App\Services\BookingService;
use App\Services\PaymentPolicy;

/** US-12 Book a Ride: the customer confirms the quoted journey (log-in required, A4). */
final class BookingController extends Controller
{
    public function show(): void
    {
        $draft = Session::get('draft');
        if (!$draft) {
            Session::flash('info', 'Start by getting a quote for your journey.');
            $this->redirect('/quote');
        }
        $customer = Auth::customer();
        $this->view('customer/book', [
            'title'    => 'Book your ride',
            'draft'    => $draft,
            'customer' => $customer,
            'payment'  => PaymentPolicy::forCustomer((int) $customer['customer_id']),
        ]);
    }

    public function confirm(): void
    {
        $draft = Session::get('draft');
        if (!$draft) {
            $this->redirect('/quote');
        }
        $customer = Auth::customer();
        $errors = [];

        // G1: updates by email or SMS; a customer without an email gets SMS.
        $notify = $this->input('notify_channel') === 'email' && $customer['email'] ? 'email' : 'sms';

        $payment = PaymentPolicy::forCustomer((int) $customer['customer_id']);
        $option = (string) $this->input('payment_option', '');
        if (!in_array($option, $payment['options'], true)) {
            $errors['payment_option'] = $payment['options'] ? 'Choose how you will pay.' : $payment['message'];
        }
        if ($errors) {
            $this->back('/book', $errors, $_POST);
        }

        $result = (new BookingService())->create($draft, (int) $customer['customer_id'], [
            'channel'        => 'online',
            'notify_channel' => $notify,
            'payment_option' => $option,
        ]);
        if (!$result['ok']) {
            Session::flash('error', $result['message']);
            $this->redirect('/quote/result');
        }

        Session::forget('draft');
        Session::forget('draft_check');
        $this->redirect('/book/confirmed/' . $result['booking_ref']);
    }

    public function confirmed(string $ref): void
    {
        $booking = Booking::findForCustomer($ref, (int) Auth::customerId());
        if (!$booking) {
            $this->notFound();
        }
        $this->view('customer/booking_confirmed', ['title' => 'Booking confirmed', 'b' => $booking]);
    }
}
