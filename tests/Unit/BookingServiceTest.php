<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Services\BookingService;
use App\Services\QuoteService;

require_once dirname(__DIR__) . '/fixtures.php';

// The clock is fixed to Wednesday 9 Dec 2026 12:00 so that seeded shifts are predictable.
$now = new DateTimeImmutable('2026-12-09 12:00:00');
$quote = function (array $over = []) use ($now) {
    Clock::setFixed($now);
    $in = array_merge([
        'service' => 'standard', 'pickup_place_id' => 1, 'dropoff_place_id' => 2, 'when' => 'advance',
        'date' => '2026-12-10', 'time' => '15:00', 'passengers' => 2, 'cab_type' => 'MPV',
    ], $over);
    $r = (new QuoteService())->build($in, true, $now);
    if ($r['errors']) {
        throw new RuntimeException('Quote errors: ' . json_encode($r['errors']));
    }
    return $r['draft'];
};
$opts = ['channel' => 'online', 'notify_channel' => 'email', 'payment_option' => 'pay_driver'];

return [
    'C3 an advance booking must be 30 minutes to 90 days ahead' => function () use ($now) {
        assert_true(BookingService::advanceWindowError($now->modify('+29 minutes'), $now) !== null, '29 min');
        assert_same(null, BookingService::advanceWindowError($now->modify('+30 minutes'), $now));
        assert_true(BookingService::advanceWindowError($now->modify('+91 days'), $now) !== null, '91 days');
    },
    'US-12 booking is Confirmed at exactly the quoted price (E7)' => function () use ($quote, $opts) {
        with_rollback(function () use ($quote, $opts) {
            $draft = $quote();
            $r = (new BookingService())->create($draft, 1, $opts);
            assert_true($r['ok'], $r['message']);
            $b = Database::one('SELECT * FROM bookings WHERE booking_id = ?', [$r['booking_id']]);
            assert_same('confirmed', $b['status']);
            assert_same(number_format($draft['quote']['total'] / 100, 2, '.', ''), $b['total_amount']);
            assert_true((bool) preg_match('/^PH[A-Z2-9]{6}$/', $b['booking_ref']), 'reference format');
        });
    },
    'TC-06 / D3 the last free pair cannot be booked twice' => function () use ($quote, $opts) {
        with_rollback(function () use ($quote, $opts) {
            // Two afternoon MPV pairs exist on Thursday 15:00.
            $svc = new BookingService();
            assert_true($svc->create($quote(), 1, $opts)['ok'], 'first');
            assert_true($svc->create($quote(), 1, $opts)['ok'], 'second');
            $third = $svc->create($quote(), 1, $opts);
            assert_false($third['ok'], 'third must be refused');
            assert_true(str_contains($third['message'], 'just booked'), $third['message']);
        });
    },
    'Daily hire creates one leg per hire day (C8)' => function () use ($quote, $opts) {
        with_rollback(function () use ($quote, $opts) {
            $draft = $quote(['service' => 'daily_hire', 'hire_days' => '3', 'hire_type' => 'london', 'stops' => [13], 'time' => '06:00', 'cab_type' => 'SALOON']);
            $r = (new BookingService())->create($draft, 1, $opts);
            assert_true($r['ok'], $r['message']);
            assert_same(3, (int) Database::value('SELECT COUNT(*) FROM booking_legs WHERE booking_id = ?', [$r['booking_id']]));
        });
    },
    'F1 a failed charge leaves no booking' => function () use ($quote, $opts) {
        with_rollback(function () use ($quote, $opts) {
            $before = (int) Database::value('SELECT COUNT(*) FROM bookings');
            $r = (new BookingService())->create($quote(), 1, $opts + ['charge' => fn () => 'Card declined']);
            assert_false($r['ok'], 'refused');
            assert_same($before, (int) Database::value('SELECT COUNT(*) FROM bookings'));
        });
    },
];
