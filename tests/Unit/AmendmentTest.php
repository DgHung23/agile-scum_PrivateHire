<?php
declare(strict_types=1);

use App\Adapters\CardGateway;
use App\Adapters\RouteService;
use App\Core\Clock;
use App\Core\Database;
use App\Models\Booking;
use App\Services\AmendmentService;
use App\Services\AssignmentService;
use App\Services\BookingService;
use App\Services\CardPayment;
use App\Services\QuoteService;
use App\Services\ReassignAlerts;
use App\Services\TripStatusService;

require_once dirname(__DIR__) . '/fixtures.php';

// Thursday 10 Dec 2026 12:00. The trip is on Thursday 17 Dec 2026 at 15:00 (more than 24 hours ahead).
$now = new DateTimeImmutable('2026-12-10 12:00:00');
$form = fn (array $over = []) => array_merge([
    'service' => 'standard', 'pickup_place_id' => 1, 'dropoff_place_id' => 2, 'when' => 'advance',
    'date' => '2026-12-17', 'time' => '15:00', 'passengers' => 2, 'cab_type' => 'MPV',
], $over);
$book = function (string $option = 'card', array $over = [], string $card = '4242 4242 4242 4242') use ($now, $form) {
    Clock::setFixed($now);
    $draft = (new QuoteService())->build($form($over), true, $now)['draft'];
    $opts = ['channel' => 'online', 'notify_channel' => 'sms', 'payment_option' => $option === 'card' ? 'prepay' : 'pay_driver'];
    if ($option === 'card') {
        $t = CardGateway::tokenise($card, '12/30', '123', $now);
        $opts += ['payment_method' => 'card', 'payment_token' => $t['token'], 'charge' => function (int $id, int $amount) {
            CardPayment::recordPayment($id, null, 'fare', $amount, 'succeeded', 'ch_test_' . $id);
            return null;
        }];
    }
    $r = (new BookingService())->create($draft, 1, $opts);
    assert_true($r['ok'], $r['message']);
    return $r['booking_id'];
};

return [
    'I7 amending keeps the reference and the booking row; the change is recorded with old and new values' => function () use ($book, $form, $now) {
        with_rollback(function () use ($book, $form, $now) {
            $id = $book('pay_driver');
            $ref = Booking::find($id)['booking_ref'];
            $r = (new AmendmentService())->amend($id, $form(['dropoff_place_id' => 4]), 'customer');
            assert_true($r['ok'], $r['message']);
            $b = Booking::find($id);
            assert_same($ref, $b['booking_ref']);
            assert_same(4, (int) $b['dropoff_place_id']);
            $c = Database::one('SELECT * FROM booking_changes WHERE booking_id = ?', [$id]);
            assert_same('customer_amend', $c['change_type']);
            assert_same(2, (int) json_decode($c['old_values'], true)['dropoff_place_id']);
            assert_same(1, (int) Database::value("SELECT COUNT(*) FROM notifications WHERE booking_id = ? AND type = 'booking_amended'", [$id]), 'G5 sent');
            assert_same(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'booking_amended' AND entity_id = ?", [$id]));
        });
    },
    'I7 within 24 hours of pickup the date and time cannot be moved, but the destination can change' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('pay_driver');
            Clock::setFixed(new DateTimeImmutable('2026-12-16 16:00:00'));
            $t = AmendmentService::terms(Booking::find($id), Clock::now());
            assert_true($t['allowed'] && $t['time_locked'], 'locked');
            $r = (new AmendmentService())->amend($id, $form(['time' => '17:00']), 'customer');
            assert_false($r['ok'], 'time moved');
            assert_true(isset($r['errors']['date']), 'message next to the date');
            assert_same('2026-12-17 15:00:00', Booking::find($id)['pickup_at']);
            assert_true((new AmendmentService())->amend($id, $form(['dropoff_place_id' => 4]), 'customer')['ok'], 'destination');
        });
    },
    'I7 more than 24 hours ahead the date and time can move; availability is checked again' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('pay_driver');
            $r = (new AmendmentService())->amend($id, $form(['time' => '16:00']), 'customer');
            assert_true($r['ok'], $r['message']);
            assert_same('2026-12-17 16:00:00', Booking::find($id)['pickup_at']);
            $bad = (new AmendmentService())->amend($id, $form(['date' => '2026-12-10', 'time' => '12:10']), 'customer');
            assert_false($bad['ok'], 'less than 30 minutes ahead');
        });
    },
    'I4 once the driver is En Route only the destination or an extra stop can change; the pickup says Please call us' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('pay_driver');
            Database::query("UPDATE bookings SET status = 'en_route', driver_id = 7, vehicle_id = 4 WHERE booking_id = ?", [$id]);
            $t = AmendmentService::terms(Booking::find($id), Clock::now());
            assert_same('on_the_way', $t['stage']);
            $r = (new AmendmentService())->amend($id, $form(['pickup_place_id' => 4]), 'customer');
            assert_false($r['ok'], 'pickup');
            assert_true(str_contains($r['errors']['pickup_place_id'], 'Please call us'), $r['errors']['pickup_place_id']);
            assert_false((new AmendmentService())->amend($id, $form(['cab_type' => 'SALOON']), 'customer')['ok'], 'cab type');
            assert_true((new AmendmentService())->amend($id, $form(['dropoff_place_id' => 4]), 'customer')['ok'], 'destination');
            Database::query("UPDATE bookings SET status = 'completed' WHERE booking_id = ?", [$id]);
            assert_false(AmendmentService::terms(Booking::find($id), Clock::now())['allowed'], 'finished');
        });
    },
    'E9 the price is worked out again with the tariff the booking was made under, not the current one' => function () use ($book, $form, $now) {
        with_rollback(function () use ($book, $form, $now) {
            $id = $book('pay_driver');
            $b = Booking::find($id);
            $t = Database::one('SELECT * FROM tariffs WHERE tariff_id = ?', [$b['tariff_id']]);
            unset($t['tariff_id']);
            foreach (['first_tier_rate', 'second_tier_rate'] as $k) {
                $t[$k] = number_format((float) $t[$k] * 2, 2, '.', '');
            }
            $t['effective_from'] = '2026-12-01 00:00:00';
            Database::insert('tariffs', $t);
            $p = AmendmentService::preview($b, $form(['dropoff_place_id' => 4]), $now);
            assert_true($p['ok'], json_encode($p['errors']));
            $same = (new QuoteService())->build($form(['dropoff_place_id' => 4]), true, $now, App\Models\Tariff::find((int) $b['tariff_id']))['draft']['quote']['total'];
            $current = (new QuoteService())->build($form(['dropoff_place_id' => 4]), true, $now)['draft']['quote']['total'];
            assert_same($same, $p['new_total']);
            assert_true($current > $same, 'the new tariff would cost more');
        });
    },
    'F8 a higher price is charged to the card; a lower price is refunded' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('card');
            $old = (float) Booking::find($id)['total_amount'];
            $r = (new AmendmentService())->amend($id, $form(['dropoff_place_id' => 4]), 'customer');
            assert_true($r['ok'], $r['message']);
            $new = (float) Booking::find($id)['total_amount'];
            $row = Database::one("SELECT * FROM payments WHERE booking_id = ? AND purpose = 'fare' ORDER BY payment_id DESC LIMIT 1", [$id]);
            if ($new > $old) {
                assert_same(['in', number_format($new - $old, 2, '.', '')], [$row['direction'], $row['amount']]);
                $back = (new AmendmentService())->amend($id, $form(['dropoff_place_id' => 2]), 'customer');
                assert_true($back['ok'], $back['message']);
                assert_same('refund', Database::value("SELECT direction FROM payments WHERE booking_id = ? ORDER BY payment_id DESC LIMIT 1", [$id]));
            } else {
                assert_same('refund', $row['direction']);
            }
            assert_same(number_format($old, 2, '.', ''), Booking::find($id)['total_amount']);
        });
    },
    'F8 if the extra charge fails the change is not saved' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            // 4000 0000 0000 0341: approved now, later charges on the saved token fail.
            $id = $book('card', ['dropoff_place_id' => 2, 'cab_type' => 'SALOON', 'passengers' => 1], '4000 0000 0000 0341');
            $before = Booking::find($id);
            $r = (new AmendmentService())->amend($id, $form(['cab_type' => 'MPV', 'passengers' => 1]), 'customer');
            assert_false($r['ok'], 'declined');
            assert_true(str_contains($r['message'], 'nothing was changed'), $r['message']);
            $after = Booking::find($id);
            assert_same([$before['type_code'], $before['total_amount']], [$after['type_code'], $after['total_amount']]);
            assert_same(0, (int) Database::value('SELECT COUNT(*) FROM booking_changes WHERE booking_id = ?', [$id]));
        });
    },
    'F8 pay the driver: the amount due is updated; En Route prepaid: the driver collects the difference' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('pay_driver');
            assert_true((new AmendmentService())->amend($id, $form(['cab_type' => 'MPV', 'dropoff_place_id' => 4]), 'customer')['ok']);
            assert_same(0, (int) Database::value("SELECT COUNT(*) FROM payments WHERE booking_id = ?", [$id]));
            $paid = $book('card');
            Database::query("UPDATE bookings SET status = 'en_route', driver_id = 7, vehicle_id = 4 WHERE booking_id = ?", [$paid]);
            $r = (new AmendmentService())->amend($paid, $form(['dropoff_place_id' => 4]), 'customer');
            assert_true($r['ok'], $r['message']);
            $b = Booking::find($paid);
            if ((float) $b['total_amount'] > 0 && str_contains($r['message'], 'driver collects')) {
                Database::query("UPDATE bookings SET status = 'completed' WHERE booking_id = ?", [$paid]);
                assert_true(App\Services\DriverCollection::isDue(Booking::find($paid)), 'driver collects the difference');
                assert_same(true, TripStatusService::amountDue(Booking::find($paid)) > 0);
            }
        });
    },
    'I7 a change that makes the assigned driver unsuitable alerts Control Centre to reassign' => function () use ($book, $form, $now) {
        with_rollback(function () use ($book, $form, $now) {
            $id = $book('pay_driver');
            $a = (new AssignmentService())->assign($id, 7, 3);
            assert_true($a['ok'], $a['message']);
            assert_same(0, count(array_filter(ReassignAlerts::all($now), fn ($x) => (int) $x['booking']['booking_id'] === $id)));
            $r = (new AmendmentService())->amend($id, $form(['cab_type' => 'SALOON', 'passengers' => 2]), 'customer');
            assert_true($r['ok'], $r['message']);
            assert_true(str_contains($r['message'], 'alerted'), $r['message']);
            assert_same(1, count(array_filter(ReassignAlerts::all($now), fn ($x) => (int) $x['booking']['booking_id'] === $id)));
        });
    },
    'I10 staff amend with a reason; the staff member and reason are stored' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('pay_driver');
            $r = (new AmendmentService())->amend($id, $form(['passengers' => 1]), 'staff', 2, 'Caller has one fewer passenger');
            assert_true($r['ok'], $r['message']);
            $c = Database::one('SELECT * FROM booking_changes WHERE booking_id = ?', [$id]);
            assert_same(['staff_amend', 2, 'Caller has one fewer passenger'], [$c['change_type'], (int) $c['changed_by_staff_id'], $c['reason']]);
            assert_same('Caller has one fewer passenger', Database::value("SELECT reason FROM audit_logs WHERE action = 'booking_amended' AND entity_id = ? AND actor_staff_id = 2", [$id]));
        });
    },
    'I4 an extra stop is added to the same booking and the price follows the longer route' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('pay_driver');
            $before = Booking::find($id);
            $r = (new AmendmentService())->amend($id, $form(['via_place_id' => 4]), 'customer');
            assert_true($r['ok'], $r['message']);
            $b = Booking::find($id);
            assert_same(4, (int) $b['via_place_id']);
            assert_true($b['via_address'] !== '', 'the address of the stop is stored');
            assert_same(RouteService::routeMiles([1, 4, 2]), (float) $b['distance_miles']);
            assert_true((float) $b['total_amount'] > (float) $before['total_amount'], 'the longer route costs more');
        });
    },
    'I4 once the driver is En Route an extra stop is still allowed and the driver collects the difference' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('card');
            Database::query("UPDATE bookings SET status = 'en_route', driver_id = 7, vehicle_id = 4 WHERE booking_id = ?", [$id]);
            $r = (new AmendmentService())->amend($id, $form(['via_place_id' => 4]), 'customer');
            assert_true($r['ok'], $r['message']);
            assert_true(str_contains($r['message'], 'driver collects'));
            assert_same(4, (int) Booking::find($id)['via_place_id']);
        });
    },
    'I4 the extra stop must differ from the pickup and the destination, and it can be removed again' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book('pay_driver');
            foreach ([1, 2] as $same) {
                $r = (new AmendmentService())->amend($id, $form(['via_place_id' => $same]), 'customer');
                assert_false($r['ok']);
                assert_true(isset($r['errors']['via_place_id']));
            }
            $price = Booking::find($id)['total_amount'];
            assert_true((new AmendmentService())->amend($id, $form(['via_place_id' => 4]), 'customer')['ok']);
            assert_true((new AmendmentService())->amend($id, $form(['via_place_id' => '']), 'customer')['ok']);
            $b = Booking::find($id);
            assert_same(null, $b['via_place_id']);
            assert_same($price, $b['total_amount']);
        });
    },
];
