<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Services\PaymentPolicy;

require_once dirname(__DIR__) . '/fixtures.php';

$now = new DateTimeImmutable('2026-12-09 12:00:00');

return [
    'US-19 pay the driver is offered to a customer in good standing (F2)' => function () use ($now) {
        with_rollback(function () use ($now) {
            Clock::setFixed($now);
            assert_true(in_array('pay_driver', PaymentPolicy::forCustomer(1)['options'], true), 'offered');
        });
    },
    'I9 three late cancellations or No-shows in 3 months hide pay the driver' => function () use ($now) {
        with_rollback(function () use ($now) {
            Clock::setFixed($now);
            make_booking(['status' => 'cancelled', 'is_late_cancel' => 1, 'cancelled_at' => '2026-11-01 10:00:00']);
            make_booking(['status' => 'no_show', 'no_show_at' => '2026-11-15 10:00:00']);
            assert_true(in_array('pay_driver', PaymentPolicy::forCustomer(1)['options'], true), 'two strikes');
            make_booking(['status' => 'no_show', 'no_show_at' => '2026-12-01 10:00:00']);
            $p = PaymentPolicy::forCustomer(1);
            assert_false(in_array('pay_driver', $p['options'], true), 'three strikes');
            assert_same(3, $p['strikes']);
        });
    },
    'I9 the block lifts by itself when a strike is older than 3 months' => function () use ($now) {
        with_rollback(function () use ($now) {
            Clock::setFixed($now);
            make_booking(['status' => 'cancelled', 'is_late_cancel' => 1, 'cancelled_at' => '2026-08-01 10:00:00']);
            make_booking(['status' => 'no_show', 'no_show_at' => '2026-11-15 10:00:00']);
            make_booking(['status' => 'no_show', 'no_show_at' => '2026-12-01 10:00:00']);
            assert_same(2, PaymentPolicy::strikes(1));
            assert_true(in_array('pay_driver', PaymentPolicy::forCustomer(1)['options'], true), 'lifted');
        });
    },
];
