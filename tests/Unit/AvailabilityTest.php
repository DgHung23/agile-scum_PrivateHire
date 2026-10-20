<?php
declare(strict_types=1);

use App\Services\AvailabilityService;
use App\Services\ShiftCalendar;

require_once dirname(__DIR__) . '/fixtures.php';

// Seed data: MPV pairs on the afternoon shift (14:00-22:00) are drivers 7 (day off Saturday)
// and 10 (day off Wednesday, opted out). Thursday 10 Dec 2026 15:00 therefore has 2 MPV pairs.
$svc = new AvailabilityService();
$at = fn (string $s) => new DateTimeImmutable($s);
$win = fn (string $s, int $min = 60) => AvailabilityService::windows(new DateTimeImmutable($s), $min);

return [
    'H11 night shift 22-06 belongs to the date it starts' => function () use ($at) {
        $d = ['fixed_shift' => 'night', 'weekly_day_off' => 7];
        $s = ShiftCalendar::shiftContaining($d, $at('2026-12-11 02:00'));
        assert_same('2026-12-10 22:00', $s['start']->format('Y-m-d H:i'));
        assert_same('2026-12-11 06:00', $s['end']->format('Y-m-d H:i'));
    },
    'H11 no shift on the weekly day off' => function () use ($at) {
        $d = ['fixed_shift' => 'morning', 'weekly_day_off' => 4];
        assert_same(null, ShiftCalendar::shiftContaining($d, $at('2026-12-10 09:00')));
        assert_same('Day off', ShiftCalendar::status($d, $at('2026-12-10 09:00')));
    },
    'D1 two afternoon MPV pairs are free on Thursday 15:00' => function () use ($svc, $win) {
        with_rollback(function () use ($svc, $win) {
            $r = $svc->check('MPV', $win('2026-12-10 15:00'));
            assert_true($r['available'], 'available');
            assert_same(2, $r['free_pairs']);
        });
    },
    'D1 confirmed bookings without a driver use up the pairs' => function () use ($svc, $win) {
        with_rollback(function () use ($svc, $win) {
            make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60]);
            assert_same(1, $svc->check('MPV', $win('2026-12-10 15:30'))['free_pairs']);
            make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:15:00', 'duration_minutes' => 60]);
            $r = $svc->check('MPV', $win('2026-12-10 15:30'));
            assert_false($r['available'], 'available');
        });
    },
    'D1 the 30-minute buffer after a trip still blocks the pair' => function () use ($svc, $win) {
        with_rollback(function () use ($svc, $win) {
            make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60, 'driver_id' => 7, 'vehicle_id' => 4, 'status' => 'driver_assigned']);
            make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60, 'driver_id' => 10, 'vehicle_id' => 5, 'status' => 'driver_assigned']);
            assert_false($svc->check('MPV', $win('2026-12-10 16:20'))['available'], 'inside buffer');
            assert_true($svc->check('MPV', $win('2026-12-10 16:30'))['available'], 'after buffer');
        });
    },
    'D1 a trip must end inside the shift unless the driver opted out (H11)' => function () use ($svc, $win) {
        with_rollback(function () use ($svc, $win) {
            // 21:00 + 3 hours ends after 22:00: only driver 10 (opted out) can take it.
            assert_same(1, $svc->check('MPV', $win('2026-12-10 21:00', 180))['free_pairs']);
        });
    },
    'M2 a cab in Maintenance is never offered' => function () use ($svc, $win) {
        with_rollback(function () use ($svc, $win) {
            App\Core\Database::query("UPDATE vehicles SET status = 'maintenance' WHERE vehicle_id = 4");
            assert_same(1, $svc->check('MPV', $win('2026-12-10 15:00'))['free_pairs']);
        });
    },
    'D2 alternatives offer other times and other cab types' => function () use ($svc, $at) {
        with_rollback(function () use ($svc, $at) {
            make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60]);
            make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60]);
            $alt = $svc->alternatives('MPV', $at('2026-12-10 15:00'), 60, 0, 5, false, $at('2026-12-09 12:00'));
            assert_true(count($alt['times']) > 0, 'other times');
            assert_same('MINIBUS', $alt['types'][0]['type_code'] ?? null);
        });
    },
];
