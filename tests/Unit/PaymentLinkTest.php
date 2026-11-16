<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Services\PaymentLinkService;
use App\Services\PaymentPolicy;
use App\Services\QuoteService;

require_once dirname(__DIR__) . '/fixtures.php';

$now = new DateTimeImmutable('2026-12-09 12:00:00');
$draft = function () use ($now) {
    Clock::setFixed($now);
    $r = (new QuoteService())->build([
        'service' => 'standard', 'pickup_place_id' => 1, 'dropoff_place_id' => 2, 'when' => 'advance',
        'date' => '2026-12-10', 'time' => '15:00', 'passengers' => 2, 'cab_type' => 'MPV',
    ], false, $now);
    return $r['draft'];
};
$card = fn (string $number) => ['card_number' => $number, 'card_expiry' => '12/28', 'card_cvv' => '123'];
$send = function () use ($draft) {
    $id = PaymentLinkService::sendForBooking($draft(), 2, 'phone', 2, 'http://test');
    return PaymentLinkService::findById($id);
};

return [
    'F3 staff get a payment link instead of the card option' => function () {
        with_rollback(function () {
            $options = PaymentPolicy::forStaffBooking(2)['options'];
            assert_true(in_array('link', $options, true), 'link offered');
            assert_false(in_array('card', $options, true), 'no card field for staff');
        });
    },
    'F3 the SMS link is for the quoted amount and expires after 30 minutes' => function () use ($send, $now) {
        with_rollback(function () use ($send, $now) {
            $link = $send();
            assert_same('sent', $link['status']);
            assert_same($now->modify('+30 minutes')->format('Y-m-d H:i:s'), $link['expires_at']);
            $sms = Database::one("SELECT * FROM notifications WHERE type = 'payment_link' ORDER BY notification_id DESC LIMIT 1");
            assert_true(str_contains($sms['body'], 'http://test/pay/' . $link['token']), 'link in SMS');
            Clock::setFixed($now->modify('+30 minutes'));
            assert_same('expired', PaymentLinkService::findById((int) $link['link_id'])['status']);
        });
    },
    'F4 a declined card creates no booking; a good card books once' => function () use ($send, $card) {
        with_rollback(function () use ($send, $card) {
            $link = $send();
            $before = (int) Database::value('SELECT COUNT(*) FROM bookings');
            assert_false(PaymentLinkService::pay($link['token'], $card('4000000000000002'))['ok'], 'declined');
            assert_same($before, (int) Database::value('SELECT COUNT(*) FROM bookings'));
            $r = PaymentLinkService::pay($link['token'], $card('4242424242424242'));
            assert_true($r['ok'], $r['message']);
            $b = Database::one('SELECT * FROM bookings WHERE booking_ref = ?', [$r['booking_ref']]);
            assert_same(['phone', 'prepay', 2, 'sms'], [$b['channel'], $b['payment_option'], (int) $b['created_by_staff_id'], $b['notify_channel']]);
            assert_same('0.00', $b['online_discount']);
            assert_false(PaymentLinkService::pay($link['token'], $card('4242424242424242'))['ok'], 'used link');
            assert_same($before + 1, (int) Database::value('SELECT COUNT(*) FROM bookings'));
        });
    },
];
