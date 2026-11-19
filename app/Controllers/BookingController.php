<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Adapters\CardGateway;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Session;
use App\Models\Booking;
use App\Services\AvailabilityService;
use App\Services\BalanceService;
use App\Services\BookingService;
use App\Services\CardPayment;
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
        $this->stopWhenOwing((int) $customer['customer_id']);
        $this->view('customer/book', [
            'title'    => 'Book your ride',
            'draft'    => $draft,
            'customer' => $customer,
            'payment'  => PaymentPolicy::forCustomer((int) $customer['customer_id']),
            'cards'    => CardPayment::savedCards((int) $customer['customer_id']),
        ]);
    }

    public function confirm(): void
    {
        $draft = Session::get('draft');
        if (!$draft) {
            $this->redirect('/quote');
        }
        $customer = Auth::customer();
        $this->stopWhenOwing((int) $customer['customer_id']);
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

        $opts = [
            'channel'        => 'online',
            'notify_channel' => $notify,
            'payment_option' => $option === 'card' ? 'prepay' : 'pay_driver',
        ];

        $auth = null;
        $card = null;
        if ($option === 'card') {
            // US-17: the bank checks the card and holds the amount (F1).
            $card = CardPayment::fromForm($_POST, (int) $customer['customer_id']);
            if (!$card['ok']) {
                $this->back('/book', $card['errors'], $_POST);
            }
            $hold = CardGateway::authorise($card['token'], $draft['quote']['total']);
            if (!$hold['ok']) {
                // F4: no booking; everything entered is kept to retry or change the method.
                $this->back('/book', ['card_number' => $hold['message']], $_POST);
            }
            $auth = $hold['auth'];
            $opts['payment_method'] = 'card';
            $opts['payment_token'] = $card['token'];
            // Taken only after the second availability check (D3, F1).
            $opts['charge'] = function (int $bookingId, int $amount) use ($auth, $card) {
                $cap = CardGateway::capture($auth);
                if (!$cap['ok']) {
                    return $cap['message'];
                }
                CardPayment::recordPayment($bookingId, $card['card_id'], 'fare', $amount, 'succeeded', $cap['ref']);
                return null;
            };
        }

        $result = (new BookingService())->create($draft, (int) $customer['customer_id'], $opts);
        if (!$result['ok']) {
            if ($auth) {
                CardGateway::void($auth);
            }
            Session::flash('error', $result['message']);
            if ($result['message'] === BookingService::TAKEN) {
                // TC-06, TC-07: show the alternatives for the journey (D2).
                $start = $draft['when'] === 'asap' ? Clock::now() : new \DateTimeImmutable($draft['pickup_at']);
                Session::set('draft_check', [
                    'availability' => ['available' => false, 'free_pairs' => 0, 'reason' => $result['message']],
                    'alternatives' => (new AvailabilityService())->alternatives($draft['cab_type'], $start, (int) $draft['duration'], (float) ($draft['hire_days'] ?? 0), (int) $draft['passengers'], $draft['hire_type'] === 'away', Clock::now()),
                ]);
            }
            $this->redirect('/quote/result');
        }

        if ($card && !$card['card_id'] && !empty($_POST['save_card'])) {
            CardPayment::saveCard((int) $customer['customer_id'], $card['new']);
        }

        Session::forget('draft');
        Session::forget('draft_check');
        $this->redirect('/book/confirmed/' . $result['booking_ref']);
    }

    /** F9: a customer who owes money is sent to the pay page instead of the Book step. */
    private function stopWhenOwing(int $customerId): void
    {
        if ($message = BalanceService::blockMessage($customerId)) {
            Session::flash('error', $message);
            $this->redirect('/my/balance');
        }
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
