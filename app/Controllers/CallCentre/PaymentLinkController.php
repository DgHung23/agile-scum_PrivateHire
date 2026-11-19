<?php
declare(strict_types=1);

namespace App\Controllers\CallCentre;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Models\Booking;
use App\Models\Customer;
use App\Services\BalanceService;
use App\Services\BookingService;
use App\Services\CallerVerification;
use App\Services\PaymentLinkService;
use App\Services\PaymentPolicy;

/**
 * US-21 Send Payment Link: staff follow the link they sent, send a new one when it was declined
 * or expired, or switch to pay the driver when the customer is allowed it (F3, F4, F9, I9).
 */
final class PaymentLinkController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function status(string $id): void
    {
        $link = $this->link((int) $id);
        $policy = PaymentPolicy::forStaffBooking((int) $link['customer_id']);
        $this->view('callcentre/link_status', [
            'title'        => 'Payment link',
            'link'         => $link,
            'customer'     => Customer::find((int) $link['customer_id']),
            'booking'      => $link['booking_id'] ? Booking::find((int) $link['booking_id']) : null,
            'canPayDriver' => in_array('pay_driver', $policy['options'], true),
            'refresh'      => $link['status'] === 'sent' ? 15 : 0,
        ]);
    }

    public function resend(string $id): void
    {
        $link = $this->link((int) $id);
        if ($link['status'] === 'paid') {
            $this->redirect("/callcentre/links/$id");
        }
        PaymentLinkService::cancel((int) $id);
        if ($link['purpose'] === 'balance') {
            $new = PaymentLinkService::sendForBalance((int) $link['customer_id'], (int) Auth::staffId(), self::baseUrl());
            Session::flash('info', 'A new link was sent. The old link no longer works.');
            $this->redirect($new ? "/callcentre/links/$new" : '/callcentre');
        }
        $snap = json_decode($link['quote_snapshot'], true);
        $new = PaymentLinkService::sendForBooking($snap['draft'], (int) $link['customer_id'], $snap['channel'], (int) Auth::staffId(), self::baseUrl());
        Session::flash('info', 'A new link was sent. The old link no longer works.');
        $this->redirect("/callcentre/links/$new");
    }

    /** US-65: send an identified caller a link to pay what they owe (F9, F3). */
    public function sendBalance(string $customerId): void
    {
        $call = CallerVerification::current();
        if (!$call || (int) $call['customer_id'] !== (int) $customerId) {
            Session::flash('error', 'Identify the caller first.');
            $this->redirect('/callcentre');
        }
        $id = PaymentLinkService::sendForBalance((int) $customerId, (int) Auth::staffId(), self::baseUrl());
        if (!$id) {
            Session::flash('info', 'The customer does not owe anything.');
            $this->redirect('/callcentre/customers/' . $customerId);
        }
        Session::flash('info', 'Payment link sent by SMS. The balance is cleared when the customer pays.');
        $this->redirect("/callcentre/links/$id");
    }

    /** F4: after a declined or expired payment staff can switch to pay the driver (not for I9 / F9). */
    public function payDriver(string $id): void
    {
        $link = $this->link((int) $id);
        if ($link['status'] === 'paid') {
            $this->redirect("/callcentre/links/$id");
        }
        $policy = PaymentPolicy::forStaffBooking((int) $link['customer_id']);
        if (!in_array('pay_driver', $policy['options'], true)) {
            Session::flash('error', $policy['message'] ?: 'Pay the driver is not available for this customer.');
            $this->redirect("/callcentre/links/$id");
        }
        PaymentLinkService::cancel((int) $id);
        $snap = json_decode($link['quote_snapshot'], true);
        $r = (new BookingService())->create($snap['draft'], (int) $link['customer_id'], [
            'channel'        => $snap['channel'],
            'staff_id'       => Auth::staffId(),
            'notify_channel' => 'sms',
            'payment_option' => 'pay_driver',
        ]);
        if (!$r['ok']) {
            Session::flash('error', $r['message']);
            $this->redirect('/callcentre/book');
        }
        Session::flash('success', 'Booking ' . $r['booking_ref'] . ' confirmed with pay the driver. The confirmation was sent by SMS.');
        $this->redirect('/callcentre/bookings/' . $r['booking_ref']);
    }

    public static function baseUrl(): string
    {
        $scheme = !empty($_SERVER['HTTPS']) ? 'https' : 'http';
        return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(url('/'), '/');
    }

    private function link(int $id): array
    {
        $link = PaymentLinkService::findById($id);
        if (!$link) {
            $this->notFound();
        }
        return $link;
    }
}
