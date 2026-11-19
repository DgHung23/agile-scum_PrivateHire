<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Services\BalanceService;
use App\Services\CardPayment;

/** US-65 Pay Outstanding Balance: the customer sees what they owe and pays it in full (F9). */
final class BalanceController extends Controller
{
    public function show(): void
    {
        $cid = (int) Auth::customerId();
        $this->view('customer/balance', [
            'title'    => 'What you owe',
            'balances' => BalanceService::open($cid),
            'owed'     => BalanceService::owed($cid),
            'cards'    => CardPayment::savedCards($cid),
        ]);
    }

    public function pay(): void
    {
        $cid = (int) Auth::customerId();
        $method = $this->input('method') === 'paypal' ? 'paypal' : 'card';
        $r = BalanceService::pay($cid, $method, $_POST);
        if (!$r['ok']) {
            $this->back('/my/balance', $r['errors'] ?? ['method' => $r['message']], $_POST);
        }
        Session::flash('success', $r['message']);
        $this->redirect('/my/balance/receipt/' . $r['receipt_ref']);
    }

    public function receipt(string $ref): void
    {
        $receipt = BalanceService::receipt((int) Auth::customerId(), $ref);
        if (!$receipt) {
            $this->notFound();
        }
        $this->view('customer/balance_receipt', ['title' => 'Receipt ' . $ref, 'receipt' => $receipt]);
    }
}
