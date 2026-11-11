<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Models\Booking;
use App\Services\NoShowService;
use App\Services\PaymentPolicy;

require_once dirname(__DIR__) . '/fixtures.php';

$t = fn (string $s) => new DateTimeImmutable("2026-12-10 $s");
$svc = new NoShowService();
// As TC-02: airport pickup, MPV, meet & greet, £87.55; landed 10:00, international (30 min free).
$airport = fn (array $over = []) => make_booking(array_merge([
    'service_type' => 'airport', 'type_code' => 'MPV', 'flight_number' => 'BA117', 'flight_type' => 'international',
    'meet_and_greet' => 1, 'pickup_at' => '2026-12-10 10:00:00', 'actual_landing_at' => '2026-12-10 10:00:00',
    'driver_id' => 8, 'vehicle_id' => 4, 'status' => 'arrived', 'arrived_at' => '2026-12-10 09:55:00',
    'base_fare' => '78.00', 'surcharges' => '25.00', 'online_discount' => '15.45', 'total_amount' => '87.55',
], $over));

return [
    'H8 a No-show only after the extra waiting time has ended' => function () use ($svc, $airport, $t) {
        with_rollback(function () use ($svc, $airport, $t) {
            $id = $airport();
            // Free until 10:30, extra waiting until 11:00.
            Clock::setFixed($t('10:59'));
            assert_false($svc->record($id, 3, 'x')['ok'], 'too early');
            Clock::setFixed($t('11:00'));
            assert_true($svc->record($id, 3, 'x')['ok'], 'allowed');
        });
    },
    'TC-09 prepaid No-show keeps the full £87.55, no refund, no waiting fee (I8)' => function () use ($svc, $airport, $t) {
        with_rollback(function () use ($svc, $airport, $t) {
            $id = $airport(['payment_option' => 'prepay', 'payment_method' => 'card', 'payment_token' => 'tok_visa_4242_a_x']);
            Clock::setFixed($t('11:05'));
            $r = $svc->record($id, 3, 'Customer could not be reached');
            assert_true($r['ok'], $r['message']);
            assert_same('no_show', Booking::find($id)['status']);
            assert_same(0, (int) Database::value("SELECT COUNT(*) FROM payments WHERE booking_id = ? AND direction = 'refund'", [$id]));
            assert_same(0, (int) Database::value("SELECT COUNT(*) FROM booking_fees WHERE booking_id = ?", [$id]));
            assert_same(1, PaymentPolicy::strikes(1), 'counts as one late cancellation');
        });
    },
    'I8, F9 pay the driver: the fare stays owed on the booking' => function () use ($svc, $airport, $t) {
        with_rollback(function () use ($svc, $airport, $t) {
            $id = $airport();
            Clock::setFixed($t('11:05'));
            $svc->record($id, 3, 'x');
            assert_same('no_show', Booking::find($id)['status']);
        });
    },
    'H8 "on the way" extends the wait once by 30 minutes' => function () use ($svc, $airport, $t) {
        with_rollback(function () use ($svc, $airport, $t) {
            $id = $airport();
            Clock::setFixed($t('11:00'));
            assert_true($svc->extendWait($id, 3)['ok'], 'extended');
            assert_false($svc->record($id, 3, 'x')['ok'], 'not before 11:30');
            assert_false($svc->extendWait($id, 3)['ok'], 'only once');
            Clock::setFixed($t('11:30'));
            assert_true($svc->record($id, 3, 'x')['ok'], 'after the extension');
        });
    },
    'I13 a trip away No-show on day 1 cancels it and refunds the other days and nights' => function () use ($svc, $t) {
        with_rollback(function () use ($svc, $t) {
            // Example 6: 3 days away, MPV, £1,266.50 = (£1,170 + £320 overnight) - 15%.
            $id = make_booking([
                'service_type' => 'daily_hire', 'type_code' => 'MPV', 'hire_days' => 3, 'daily_hire_type' => 'away',
                'pickup_at' => '2026-12-10 06:00:00', 'duration_minutes' => 480, 'driver_id' => 8, 'vehicle_id' => 4,
                'status' => 'arrived', 'arrived_at' => '2026-12-10 05:55:00', 'payment_option' => 'prepay', 'payment_token' => 'tok_visa_4242_a_x',
                'base_fare' => '1170.00', 'surcharges' => '320.00', 'online_discount' => '223.50', 'total_amount' => '1266.50',
            ]);
            for ($d = 1; $d <= 3; $d++) {
                Database::insert('booking_legs', ['booking_id' => $id, 'day_number' => $d, 'leg_date' => '2026-12-1' . ($d - 1), 'driver_id' => 8, 'vehicle_id' => 4]);
            }
            Database::insert('payments', ['booking_id' => $id, 'method' => 'card', 'purpose' => 'fare', 'amount' => '1266.50', 'status' => 'succeeded', 'provider_ref' => 'ch_x', 'created_at' => '2026-12-01 10:00:00']);
            Clock::setFixed($t('06:59'));
            assert_false($svc->record($id, 3, 'x')['ok'], 'before 60 minutes');
            Clock::setFixed($t('07:00'));
            $r = $svc->record($id, 3, 'x');
            assert_true($r['ok'], $r['message']);
            // Day 1 = £1,170 / 3 - 15% = £331.50; refund £935.00.
            $refund = Database::value("SELECT amount FROM payments WHERE booking_id = ? AND direction = 'refund'", [$id]);
            assert_same(93500, Money::toPence($refund));
            assert_same('no_show', Booking::find($id)['status']);
        });
    },
];
