<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Models\Booking;
use App\Services\TripStatusService;

require_once dirname(__DIR__) . '/fixtures.php';

$t = fn (string $s) => new DateTimeImmutable("2026-12-10 $s");
$svc = new TripStatusService();
// Local 6 miles, Saloon, online = £15.30, driver 1 (morning shift), pickup Thu 10 Dec 10:00.
$trip = fn (array $over = []) => make_booking(array_merge([
    'pickup_at' => '2026-12-10 10:00:00', 'driver_id' => 1, 'vehicle_id' => 1, 'status' => 'driver_assigned',
], $over));
$run = function (int $id, array $steps) use ($svc, $t) {
    foreach ($steps as $time => $to) {
        Clock::setFixed($t($time));
        $r = $svc->advance($id, (int) Booking::find($id)['driver_id'], $to);
        if (!$r['ok']) {
            throw new RuntimeException("$to at $time: " . $r['message']);
        }
    }
};

return [
    'H4 the trip moves in order only' => function () use ($svc, $trip, $t) {
        with_rollback(function () use ($svc, $trip, $t) {
            $id = $trip();
            Clock::setFixed($t('09:30'));
            assert_false($svc->advance($id, 1, 'arrived')['ok'], 'skip a step');
            assert_true($svc->advance($id, 1, 'en_route')['ok'], 'start');
            assert_false($svc->advance($id, 2, 'arrived')['ok'], "another driver's trip");
        });
    },
    'H9 Start journey only within 60 minutes before pickup' => function () use ($svc, $trip, $t) {
        with_rollback(function () use ($svc, $trip, $t) {
            $id = $trip();
            Clock::setFixed($t('08:59'));
            assert_false($svc->advance($id, 1, 'en_route')['ok'], 'too early');
            Clock::setFixed($t('09:00'));
            assert_true($svc->advance($id, 1, 'en_route')['ok'], 'at 60 minutes');
        });
    },
    'TC-05 / example 4: 20 minutes after free waiting adds 2 x £10 (£15.30 → £35.30)' => function () use ($run, $trip) {
        with_rollback(function () use ($run, $trip) {
            $id = $trip();
            // Free waiting 10:00-10:15; on board 10:35 = 20 minutes later.
            $run($id, ['09:40' => 'en_route', '09:58' => 'arrived', '10:35' => 'on_board', '10:55' => 'completed']);
            assert_same(2000, TripStatusService::laterCharges($id));
            assert_same(3530, TripStatusService::amountDue(Booking::find($id)));
        });
    },
    'Example 11: driver 10 minutes early, customer on time: no waiting fee' => function () use ($run, $trip) {
        with_rollback(function () use ($run, $trip) {
            $id = $trip();
            $run($id, ['09:30' => 'en_route', '09:50' => 'arrived', '10:00' => 'on_board']);
            assert_same(0, TripStatusService::laterCharges($id));
        });
    },
    'H7 the waiting fee stops at 30 extra minutes (2 blocks)' => function () use ($run, $trip) {
        with_rollback(function () use ($run, $trip) {
            $id = $trip();
            $run($id, ['09:30' => 'en_route', '10:00' => 'arrived', '11:30' => 'on_board']);
            assert_same(2000, TripStatusService::laterCharges($id));
        });
    },
    'H6 international airport: 30 minutes free from the real landing time' => function () use ($run, $trip) {
        with_rollback(function () use ($run, $trip) {
            $id = $trip(['flight_number' => 'BA117', 'flight_type' => 'international', 'actual_landing_at' => '2026-12-10 10:20:00', 'pickup_at' => '2026-12-10 10:20:00']);
            $run($id, ['09:50' => 'en_route', '10:10' => 'arrived', '10:50' => 'on_board']);
            assert_same(0, TripStatusService::laterCharges($id));
        });
    },
    'TC-10 / example 5: Daily hire with 120 actual miles and 1 h 20 over = £302.50' => function () use ($svc, $t) {
        with_rollback(function () use ($svc, $t) {
            $id = make_booking([
                'service_type' => 'daily_hire', 'hire_days' => 1, 'daily_hire_type' => 'london', 'planned_miles' => 100,
                'pickup_at' => '2026-12-10 06:00:00', 'duration_minutes' => 480, 'driver_id' => 1, 'vehicle_id' => 1,
                'status' => 'driver_assigned', 'base_fare' => '250.00', 'online_discount' => '37.50', 'total_amount' => '212.50',
            ]);
            Database::insert('booking_legs', ['booking_id' => $id, 'day_number' => 1, 'leg_date' => '2026-12-10', 'driver_id' => 1, 'vehicle_id' => 1]);
            foreach (['05:30' => 'en_route', '05:55' => 'arrived', '06:00' => 'on_board'] as $time => $to) {
                Clock::setFixed($t($time));
                assert_true($svc->advance($id, 1, $to)['ok'], $to);
            }
            Clock::setFixed($t('15:20'));
            $r = $svc->advance($id, 1, 'completed', ['actual_miles' => 120]);
            assert_true($r['ok'], $r['message']);
            $b = Booking::find($id);
            assert_same('completed', $b['status']);
            assert_same(2, (int) $b['overtime_hours']);
            assert_same(30250, TripStatusService::amountDue($b));
        });
    },
    'F7 later charges on a prepaid booking are taken with the stored token' => function () use ($run, $trip) {
        with_rollback(function () use ($run, $trip) {
            $id = $trip(['payment_option' => 'prepay', 'payment_method' => 'card', 'payment_token' => 'tok_visa_4242_a_test']);
            $run($id, ['09:40' => 'en_route', '09:58' => 'arrived', '10:35' => 'on_board', '10:55' => 'completed']);
            $paid = Database::value("SELECT SUM(amount) FROM payments WHERE booking_id = ? AND purpose = 'later_charge' AND status = 'succeeded'", [$id]);
            assert_same(2000, Money::toPence($paid));
        });
    },
];
