<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Services\BalanceService;
use App\Services\BookingService;
use App\Services\CancellationService;
use App\Services\NoShowService;
use App\Services\PaymentLinkService;
use App\Services\PaymentPolicy;
use App\Services\QuoteService;

require_once dirname(__DIR__) . '/fixtures.php';

/** US-65 Pay Outstanding Balance (F9, F7, F5, H10). */
$now = new DateTimeImmutable('2026-12-09 12:00:00');
$draft = function () use ($now) {
    Clock::setFixed($now);
    $r = (new QuoteService())->build([
        'service' => 'standard', 'pickup_place_id' => 1, 'dropoff_place_id' => 2, 'when' => 'advance',
        'date' => '2026-12-10', 'time' => '15:00', 'passengers' => 2, 'cab_type' => 'MPV',
    ], true, $now);
    if ($r['errors']) {
        throw new RuntimeException('Quote errors: ' . json_encode($r['errors']));
    }
    return $r['draft'];
};
$owe = function (int $customerId = 1, int $pence = 1530) {
    $b = make_booking(['customer_id' => $customerId, 'status' => 'no_show', 'no_show_at' => '2026-12-01 10:00:00']);
    return [$b, BalanceService::record($customerId, $b, 'no_show', $pence)];
};
$card = ['card_number' => '4242 4242 4242 4242', 'card_expiry' => '12/30', 'card_cvv' => '123'];

return [
    'F9 a cancellation fee of a pay-the-driver booking becomes an open balance' => function () {
        with_rollback(function () {
            $id = make_booking(['customer_id' => 2]);
            Clock::setFixed(new DateTimeImmutable('2026-12-10 14:15:00'));
            assert_true((new CancellationService())->cancel($id, 'customer')['ok']);
            assert_same('5.00', Database::value("SELECT amount FROM outstanding_balances WHERE booking_id = ? AND reason = 'cancel_fee' AND status = 'open'", [$id]));
            assert_same(500, PaymentPolicy::owed(2));
        });
    },
    'F9 a No-show of a pay-the-driver booking becomes an open balance' => function () {
        with_rollback(function () {
            $id = make_booking([
                'service_type' => 'airport', 'type_code' => 'MPV', 'flight_number' => 'BA117', 'flight_type' => 'international',
                'pickup_at' => '2026-12-10 10:00:00', 'actual_landing_at' => '2026-12-10 10:00:00',
                'driver_id' => 8, 'vehicle_id' => 4, 'status' => 'arrived', 'arrived_at' => '2026-12-10 09:55:00',
                'base_fare' => '78.00', 'surcharges' => '25.00', 'online_discount' => '15.45', 'total_amount' => '87.55',
            ]);
            Clock::setFixed(new DateTimeImmutable('2026-12-10 11:05:00'));
            $r = (new NoShowService())->record($id, 3, 'x');
            assert_true($r['ok'], $r['message']);
            assert_same('no_show', Database::value('SELECT reason FROM outstanding_balances WHERE booking_id = ?', [$id]));
            assert_same(8755, PaymentPolicy::owed(1));
        });
    },
    'F9 an open balance hides pay the driver until it is paid' => function () use ($now, $owe) {
        with_rollback(function () use ($now, $owe) {
            Clock::setFixed($now);
            [, $d] = $owe();
            assert_false(in_array('pay_driver', PaymentPolicy::forCustomer(1)['options'], true), 'owes');
            Database::query("UPDATE outstanding_balances SET status = 'paid' WHERE debt_id = ?", [$d]);
            assert_true(in_array('pay_driver', PaymentPolicy::forCustomer(1)['options'], true), 'paid');
        });
    },
    'F9 no new booking while a balance is open, online or by staff' => function () use ($draft, $owe) {
        with_rollback(function () use ($draft, $owe) {
            $d = $draft();
            $owe();
            $online = (new BookingService())->create($d, 1, ['channel' => 'online', 'notify_channel' => 'sms', 'payment_option' => 'pay_driver']);
            assert_false($online['ok'], 'online');
            assert_true(str_contains($online['message'], '15.30'), $online['message']);
            $phone = (new BookingService())->create($d, 1, ['channel' => 'phone', 'staff_id' => 2, 'notify_channel' => 'sms', 'payment_option' => 'pay_driver']);
            assert_false($phone['ok'], 'phone');
            assert_true(str_contains($phone['message'], 'customer owes'), $phone['message']);
        });
    },
    'F9, F5 paying by card clears every balance, issues a receipt and lets the customer book again' => function () use ($draft, $owe, $card) {
        with_rollback(function () use ($draft, $owe, $card) {
            $d = $draft();
            $owe(1, 1530);
            $owe(1, 500);
            $r = BalanceService::pay(1, 'card', $card);
            assert_true($r['ok'], $r['message']);
            assert_same(0, PaymentPolicy::owed(1));
            $rc = BalanceService::receipt(1, $r['receipt_ref']);
            assert_same(2030, $rc['total']);
            assert_same(2, count($rc['rows']));
            assert_same(null, BalanceService::receipt(2, $r['receipt_ref']), 'only the payer');
            assert_true((int) Database::value("SELECT COUNT(*) FROM notifications WHERE type = 'balance_receipt'") >= 1, 'receipt sent');
            assert_true((new BookingService())->create($d, 1, ['channel' => 'online', 'notify_channel' => 'sms', 'payment_option' => 'pay_driver'])['ok'], 'books again');
        });
    },
    'F9 a declined card leaves the balance open' => function () use ($owe) {
        with_rollback(function () use ($owe) {
            $owe();
            $r = BalanceService::pay(1, 'card', ['card_number' => '4000 0000 0000 0002', 'card_expiry' => '12/30', 'card_cvv' => '123']);
            assert_false($r['ok'], 'declined');
            assert_same(1530, PaymentPolicy::owed(1));
        });
    },
    'F9 paying with PayPal (simulated) clears the balance; a declined PayPal account does not' => function () use ($owe) {
        with_rollback(function () use ($owe) {
            [$b] = $owe();
            assert_false(BalanceService::pay(1, 'paypal', ['paypal_email' => 'declined@paypal.example.test'])['ok'], 'declined');
            assert_same(1530, PaymentPolicy::owed(1));
            assert_true(BalanceService::pay(1, 'paypal', ['paypal_email' => 'alice@example.test'])['ok'], 'paid');
            assert_same(0, PaymentPolicy::owed(1));
            assert_same('paypal', Database::value("SELECT method FROM payments WHERE booking_id = ? AND purpose = 'balance'", [$b]));
        });
    },
    'F9, F3 a phone customer pays through an SMS link that expires after 30 minutes' => function () use ($now, $owe, $card) {
        with_rollback(function () use ($now, $owe, $card) {
            Clock::setFixed($now);
            $owe(2);
            $link = PaymentLinkService::findById(PaymentLinkService::sendForBalance(2, 2, 'http://localhost'));
            assert_same('balance', $link['purpose']);
            assert_same('15.30', $link['amount']);
            Clock::setFixed($now->modify('+31 minutes'));
            assert_false(PaymentLinkService::pay($link['token'], $card)['ok'], 'expired');
            Clock::setFixed($now);
            $fresh = PaymentLinkService::findById(PaymentLinkService::sendForBalance(2, 2, 'http://localhost'));
            $r = PaymentLinkService::pay($fresh['token'], $card);
            assert_true($r['ok'], $r['message']);
            assert_same(0, PaymentPolicy::owed(2));
            assert_same('paid', PaymentLinkService::findById((int) $fresh['link_id'])['status']);
        });
    },
];
