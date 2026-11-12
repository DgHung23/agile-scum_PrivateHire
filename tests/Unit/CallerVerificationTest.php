<?php
declare(strict_types=1);

use App\Services\CallerVerification;

require_once dirname(__DIR__) . '/fixtures.php';

$alice = ['customer_id' => 1, 'full_name' => 'Alice Morgan', 'address_line' => '12 Park Lane, London', 'postcode' => 'W1K 1AA'];

return [
    'B2 two of three correct answers open the profile' => function () use ($alice) {
        with_rollback(function () use ($alice) {
            make_booking(['status' => 'completed', 'pickup_at' => '2026-11-20 09:00:00']);
            $r = CallerVerification::check($alice, ['full_name' => 'alice  morgan', 'address' => 'wrong', 'last_trip' => '2026-11-20']);
            assert_true($r['passed'], 'name + last trip');
            $r = CallerVerification::check($alice, ['full_name' => 'Alice Morgan', 'address' => 'wrong', 'last_trip' => '2026-11-19']);
            assert_false($r['passed'], 'only one correct');
        });
    },
    'B2 the postcode alone answers the address question' => function () use ($alice) {
        with_rollback(function () use ($alice) {
            make_booking(['status' => 'completed', 'pickup_at' => '2026-11-20 09:00:00']);
            $r = CallerVerification::check($alice, ['full_name' => 'Bob', 'address' => 'w1k1aa', 'last_trip' => '2026-11-20']);
            assert_true($r['checks']['address'], 'postcode');
            assert_true($r['passed'], 'postcode + last trip');
        });
    },
    'B2 a customer with no trips needs both name and address' => function () use ($alice) {
        with_rollback(function () use ($alice) {
            $r = CallerVerification::check($alice, ['full_name' => 'Alice Morgan', 'address' => '', 'last_trip' => '']);
            assert_false($r['passed'], 'name only');
            $r = CallerVerification::check($alice, ['full_name' => 'Alice Morgan', 'address' => '12 Park Lane', 'last_trip' => '']);
            assert_true($r['passed'], 'name and address');
        });
    },
];
