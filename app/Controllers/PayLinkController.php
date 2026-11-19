<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Services\BalanceService;
use App\Services\PaymentLinkService;

/** US-21: the page the caller opens from the SMS link to pay on their own phone (F3). */
final class PayLinkController extends Controller
{
    public function show(string $token): void
    {
        $link = PaymentLinkService::find($token);
        if (!$link) {
            $this->notFound();
        }
        $snap = json_decode((string) $link['quote_snapshot'], true);
        $this->view('customer/pay_link', [
            'title' => 'Pay for your ride',
            'link'  => $link,
            'draft' => $snap['draft'] ?? null,
            'token' => $token,
            'paid'  => Session::get('paid_ref_' . $link['link_id']),
            'balances' => $link['purpose'] === 'balance' ? BalanceService::open((int) $link['customer_id']) : [],
        ]);
    }

    public function pay(string $token): void
    {
        $r = PaymentLinkService::pay($token, $_POST);
        if (!$r['ok']) {
            $this->back('/pay/' . $token, ['card_number' => $r['message']]);
        }
        $link = PaymentLinkService::find($token);
        Session::set('paid_ref_' . $link['link_id'], $r['booking_ref'] ?? $r['receipt_ref']);
        $this->redirect('/pay/' . $token);
    }
}
