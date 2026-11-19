<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Models\Booking;
use App\Services\CancellationService;
use App\Services\PaymentPolicy;

require_once dirname(__DIR__) . '/fixtures.php';

// Pickup Thu 10 Dec 2026 15:00, booked Tue 1 Dec 10:00 (fixture default).
$at = fn (string $time) => new DateTimeImmutable($time);
$terms = fn (array $over, string $now) => CancellationService::terms(Booking::find(make_booking($over)), new DateTimeImmutable($now));
$prepaid = function (array $over = []) {
    $id = make_booking(['payment_option' => 'prepay', 'payment_method' => 'card'] + $over);
    Database::insert('payments', ['booking_id' => $id, 'method' => 'card', 'purpose' => 'fare', 'amount' => '15.30', 'status' => 'succeeded', 'provider_ref' => 'ch_test', 'created_at' => '2026-12-01 10:00:00']);
    return $id;
};

return [
    'I1 more than 24 hours before pickup is free' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            $t = $terms([], '2026-12-09 14:59:00');
            assert_true($t['allowed']);
            assert_same([0, false], [$t['fee'], $t['late']]);
        });
    },
    'I2 from 24 hours to 60 minutes: no fee but a late cancellation' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            assert_same([0, true], array_values(array_intersect_key($terms([], '2026-12-09 15:00:00'), ['fee' => 1, 'late' => 1])));
            assert_same([0, true], array_values(array_intersect_key($terms([], '2026-12-10 14:00:00'), ['fee' => 1, 'late' => 1])));
        });
    },
    'I3 TC-08 45 minutes before pickup: £5 fee and a late cancellation' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            $t = $terms([], '2026-12-10 14:15:00');
            assert_same([500, true], [$t['fee'], $t['late']]);
        });
    },
    'I12 within 5 minutes of booking is free even close to pickup' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            $t = $terms(['created_at' => '2026-12-10 14:20:00'], '2026-12-10 14:25:00');
            assert_same([0, false], [$t['fee'], $t['late']]);
            $t = $terms(['created_at' => '2026-12-10 14:20:00'], '2026-12-10 14:26:00');
            assert_same(500, $t['fee']);
        });
    },
    'I4 once the driver is En Route the booking cannot be cancelled' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            assert_false($terms(['status' => 'en_route', 'driver_id' => 1, 'vehicle_id' => 1], '2026-12-10 14:40:00')['allowed']);
            assert_false($terms(['status' => 'arrived', 'driver_id' => 1, 'vehicle_id' => 1], '2026-12-10 15:00:00')['allowed']);
        });
    },
    'I6 a driver more than 10 minutes late: free, even En Route' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            assert_false($terms(['status' => 'en_route', 'driver_id' => 1, 'vehicle_id' => 1], '2026-12-10 15:10:00')['allowed'], 'exactly 10 min');
            $t = $terms(['status' => 'en_route', 'driver_id' => 1, 'vehicle_id' => 1], '2026-12-10 15:11:00');
            assert_true($t['allowed']);
            assert_same([0, false], [$t['fee'], $t['late']]);
        });
    },
    'F7 prepaid: the £5 fee is taken from the refund, G5 sent' => function () use ($prepaid) {
        with_rollback(function () use ($prepaid) {
            $id = $prepaid();
            Clock::setFixed(new DateTimeImmutable('2026-12-10 14:15:00'));
            $r = (new CancellationService())->cancel($id, 'customer');
            assert_true($r['ok'], $r['message']);
            $b = Booking::find($id);
            assert_same(['cancelled', 1, 'customer'], [$b['status'], (int) $b['is_late_cancel'], $b['cancelled_by']]);
            assert_same('10.30', Database::value("SELECT amount FROM payments WHERE booking_id = ? AND direction = 'refund'", [$id]));
            assert_same('5.00', Database::value("SELECT amount FROM booking_fees WHERE booking_id = ? AND fee_type = 'cancel'", [$id]));
            assert_same('booking_cancelled', Database::value('SELECT type FROM notifications WHERE booking_id = ? ORDER BY notification_id DESC LIMIT 1', [$id]));
            assert_false((new CancellationService())->cancel($id, 'customer')['ok'], 'twice');
        });
    },
    'F9 pay the driver: the fee becomes an outstanding balance and counts as a strike' => function () {
        with_rollback(function () {
            $id = make_booking(['customer_id' => 2]);
            $before = PaymentPolicy::strikes(2);
            Clock::setFixed(new DateTimeImmutable('2026-12-10 14:15:00'));
            assert_true((new CancellationService())->cancel($id, 'customer')['ok']);
            assert_same('5.00', Database::value("SELECT amount FROM outstanding_balances WHERE booking_id = ? AND reason = 'cancel_fee'", [$id]));
            assert_same($before + 1, PaymentPolicy::strikes(2));
        });
    },
    'I13 London Daily hire is cancelled day by day under each day\'s own band' => function () use ($prepaid) {
        with_rollback(function () use ($prepaid) {
            $id = $prepaid(['service_type' => 'daily_hire', 'daily_hire_type' => 'london', 'hire_days' => '2.0', 'base_fare' => '15.30', 'online_discount' => '0.00', 'dropoff_address' => null, 'planned_itinerary' => 'x']);
            foreach ([1, 2] as $d) {
                Database::insert('booking_legs', ['booking_id' => $id, 'day_number' => $d, 'leg_date' => $d === 1 ? '2026-12-10' : '2026-12-11']);
            }
            $day2 = (int) Database::value('SELECT leg_id FROM booking_legs WHERE booking_id = ? AND day_number = 2', [$id]);
            $b = Booking::find($id);
            $now = new DateTimeImmutable('2026-12-10 14:15:00');
            assert_false(CancellationService::terms($b, $now)['allowed'], 'whole London hire');
            $leg = Database::one('SELECT * FROM booking_legs WHERE leg_id = ?', [$day2]);
            assert_same([0, false], [CancellationService::terms($b, $now, $leg)['fee'], CancellationService::terms($b, $now, $leg)['late']], 'day 2 is > 24h away');
            Clock::setFixed($now);
            assert_true((new CancellationService())->cancel($id, 'customer', null, null, $day2)['ok']);
            assert_same('confirmed', Booking::find($id)['status'], 'day 1 still booked');
            assert_same('7.65', Database::value("SELECT amount FROM payments WHERE booking_id = ? AND direction = 'refund'", [$id]));
        });
    },
    'I13 a trip away is cancelled only as a whole, before day 1 starts' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            $over = ['service_type' => 'daily_hire', 'daily_hire_type' => 'away', 'hire_days' => '2.0', 'dropoff_address' => null, 'planned_itinerary' => 'x'];
            assert_true($terms($over, '2026-12-08 10:00:00')['allowed']);
            assert_false($terms($over + ['status' => 'en_route', 'driver_id' => 1, 'vehicle_id' => 1], '2026-12-10 14:55:00')['allowed']);
        });
    },

    'I5 ASAP: free before a driver is assigned and for 5 minutes after' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            $asap = ['booking_type' => 'asap', 'pickup_at' => '2026-12-10 15:00:00', 'created_at' => '2026-12-10 14:30:00'];
            assert_same([0, false], [$terms($asap, '2026-12-10 14:50:00')['fee'], $terms($asap, '2026-12-10 14:50:00')['late']], 'not assigned');
            $assigned = $asap + ['status' => 'driver_assigned', 'driver_id' => 1, 'vehicle_id' => 1, 'driver_assigned_at' => '2026-12-10 14:40:00'];
            assert_same(0, $terms($assigned, '2026-12-10 14:45:00')['fee'], '5 minutes after');
            $t = $terms($assigned, '2026-12-10 14:46:00');
            assert_same([500, true], [$t['fee'], $t['late']], 'after 5 minutes');
        });
    },
    'I5 ASAP: En Route can still be cancelled with the fee, not once arrived' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            $enRoute = ['booking_type' => 'asap', 'status' => 'en_route', 'driver_id' => 1, 'vehicle_id' => 1, 'pickup_at' => '2026-12-10 15:00:00',
                'driver_assigned_at' => '2026-12-10 14:40:00', 'en_route_at' => '2026-12-10 14:45:00', 'estimated_arrival_at' => '2026-12-10 15:05:00'];
            assert_same(500, $terms($enRoute, '2026-12-10 14:50:00')['fee']);
            assert_false($terms(['status' => 'arrived'] + $enRoute, '2026-12-10 15:04:00')['allowed']);
        });
    },
    'I6 ASAP: more than 10 minutes late against the estimated time is free' => function () use ($terms) {
        with_rollback(function () use ($terms) {
            $enRoute = ['booking_type' => 'asap', 'status' => 'en_route', 'driver_id' => 1, 'vehicle_id' => 1, 'pickup_at' => '2026-12-10 15:00:00',
                'driver_assigned_at' => '2026-12-10 14:40:00', 'en_route_at' => '2026-12-10 14:45:00', 'estimated_arrival_at' => '2026-12-10 15:05:00'];
            assert_same(500, $terms($enRoute, '2026-12-10 15:12:00')['fee'], 'late on booked time only');
            $t = $terms($enRoute, '2026-12-10 15:16:00');
            assert_same([0, false], [$t['fee'], $t['late']]);
        });
    },
];
