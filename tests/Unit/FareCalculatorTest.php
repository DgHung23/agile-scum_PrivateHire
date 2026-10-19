<?php
declare(strict_types=1);

use App\Models\Tariff;
use App\Services\FareCalculator;

// Worked examples from the business rules (section E) and report Appendix C.
$calc = new FareCalculator(Tariff::v1());

return [
    'E1 tiered distance: 10 miles = £30, 22 miles = £60' => function () use ($calc) {
        assert_same(3000, $calc->distanceFare(10));
        assert_same(6000, $calc->distanceFare(22));
    },
    'E1 label: under 10 miles Local, 10 or more Long distance' => function () {
        assert_same('local', FareCalculator::distanceService(9.9));
        assert_same('long_distance', FareCalculator::distanceService(10));
    },
    'TC-01 / example 1: Local 6 miles, Saloon, online, £5 code = £10.30' => function () use ($calc) {
        $q = $calc->quote(['service' => 'standard', 'miles' => 6, 'cab_type' => 'SALOON', 'online' => true, 'promo' => 500]);
        assert_same(1530 - 500, $q['total']);
        assert_same('local', $q['service_type']);
    },
    'Local 6 miles, Saloon, online, no code = £15.30' => function () use ($calc) {
        $q = $calc->quote(['service' => 'standard', 'miles' => 6, 'cab_type' => 'SALOON', 'online' => true]);
        assert_same(1530, $q['total']);
        assert_same(270, $q['online_discount']);
    },
    'TC-02 / example 2: airport pickup 22 miles, MPV, meet & greet, online = £87.55' => function () use ($calc) {
        $q = $calc->quote(['service' => 'airport', 'miles' => 22, 'cab_type' => 'MPV', 'online' => true, 'airport_pickup' => true, 'meet_greet' => true]);
        assert_same(7800, $q['base_fare'], 'base x1.3');
        assert_same(2500, $q['surcharges'], 'airport + meet & greet not multiplied');
        assert_same(8755, $q['total']);
    },
    'B6: phone booking gets no online discount (same trip = £103.00)' => function () use ($calc) {
        $q = $calc->quote(['service' => 'airport', 'miles' => 22, 'cab_type' => 'MPV', 'online' => false, 'airport_pickup' => true, 'meet_greet' => true]);
        assert_same(10300, $q['total']);
        assert_same(0, $q['online_discount']);
    },
    'Meet & greet is ignored when the airport is the destination (C1)' => function () use ($calc) {
        $q = $calc->quote(['service' => 'airport', 'miles' => 22, 'cab_type' => 'SALOON', 'online' => false, 'airport_pickup' => false, 'meet_greet' => true]);
        assert_same(1000, $q['surcharges']);
    },
    'E3: hotel transfer is the distance fare only' => function () use ($calc) {
        $q = $calc->quote(['service' => 'hotel', 'miles' => 16, 'cab_type' => 'SALOON', 'online' => false]);
        assert_same(4500, $q['total']);
    },
    'TC-03 / example 3: daily hire 3 days, 380 planned miles, Saloon, online = £739.50' => function () use ($calc) {
        $q = $calc->quote(['service' => 'daily_hire', 'hire_days' => 3, 'planned_miles' => 380, 'cab_type' => 'SALOON', 'online' => true, 'hire_type' => 'london']);
        assert_same(73950, $q['total']);
    },
    'TC-11 / example 6: daily hire 3 days away, MPV, 400 miles, 2 nights, online = £1,266.50' => function () use ($calc) {
        $q = $calc->quote(['service' => 'daily_hire', 'hire_days' => 3, 'planned_miles' => 400, 'cab_type' => 'MPV', 'online' => true, 'hire_type' => 'away']);
        assert_same(2, $q['nights']);
        assert_same(126650, $q['total']);
    },
    'TC-04 / example 7: daily hire 1 day, 130 planned miles, MPV, online = £325.98 (half penny up)' => function () use ($calc) {
        $q = $calc->quote(['service' => 'daily_hire', 'hire_days' => 1, 'planned_miles' => 130, 'cab_type' => 'MPV', 'online' => true]);
        assert_same(32598, $q['total']);
    },
    'Example 8: half day, 40 miles, Saloon, online = £119.00' => function () use ($calc) {
        $q = $calc->quote(['service' => 'daily_hire', 'hire_days' => 0.5, 'planned_miles' => 40, 'cab_type' => 'SALOON', 'online' => true]);
        assert_same(11900, $q['total']);
    },
    'Example 9: half day, 70 miles, Minibus, online = £216.75' => function () use ($calc) {
        $q = $calc->quote(['service' => 'daily_hire', 'hire_days' => 0.5, 'planned_miles' => 70, 'cab_type' => 'MINIBUS', 'online' => true]);
        assert_same(21675, $q['total']);
    },
    'E6: the fare is never below the £8 minimum' => function () use ($calc) {
        $q = $calc->quote(['service' => 'standard', 'miles' => 1, 'cab_type' => 'SALOON', 'online' => true, 'promo' => 500]);
        assert_same(800, $q['total']);
    },
    'TC-10 / example 5: daily hire extras, 120 actual miles and 2 started hours = £90 on top of £212.50' => function () use ($calc) {
        $q = $calc->quote(['service' => 'daily_hire', 'hire_days' => 1, 'planned_miles' => 100, 'cab_type' => 'SALOON', 'online' => true]);
        $x = $calc->dailyHireExtras(1, 100, 120, 2, 'SALOON');
        assert_same(21250, $q['total']);
        assert_same(3000, $x['extra_miles_amount']);
        assert_same(6000, $x['overtime_amount']);
        assert_same(30250, $q['total'] + $x['extra_miles_amount'] + $x['overtime_amount']);
    },
    'E4: fewer actual miles than planned keeps the original price' => function () use ($calc) {
        $x = $calc->dailyHireExtras(3, 380, 350, 0, 'SALOON');
        assert_same(0, $x['extra_miles_amount']);
    },
];
