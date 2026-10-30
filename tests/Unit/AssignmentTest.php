<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\Booking;
use App\Services\AssignmentService;

require_once dirname(__DIR__) . '/fixtures.php';

// Thursday 10 Dec 2026. Afternoon MPV drivers: 7 Michael Green (no opt-out), 10 Emma Clarke (opt-out).
$svc = new AssignmentService();
$eligible = function (int $bookingId) use ($svc) {
    $ids = [];
    foreach ($svc->candidates(Booking::find($bookingId)) as $c) {
        if ($c['eligible']) {
            $ids[] = (int) $c['driver']['driver_id'];
        }
    }
    sort($ids);
    return $ids;
};
$at = fn (string $s) => new DateTimeImmutable($s);

return [
    'H2 only on-shift drivers with a cab of the booked type are offered' => function () use ($eligible) {
        with_rollback(function () use ($eligible) {
            $b = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60]);
            assert_same([7, 10], $eligible($b));
        });
    },
    'H2 a trip ending after the shift needs the opt-out; at most 5 hours over' => function () use ($eligible) {
        with_rollback(function () use ($eligible) {
            $b = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 21:00:00', 'duration_minutes' => 120]);
            assert_same([10], $eligible($b));
            $b2 = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 21:00:00', 'duration_minutes' => 400]);
            assert_same([], $eligible($b2));
        });
    },
    'H2 the 30-minute buffer around another trip is respected' => function () use ($eligible) {
        with_rollback(function () use ($eligible) {
            make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60, 'driver_id' => 7, 'vehicle_id' => 4, 'status' => 'driver_assigned']);
            $b = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 16:20:00', 'duration_minutes' => 30]);
            assert_same([10], $eligible($b));
        });
    },
    'H11 the shift must keep a 20-minute break outside trips and buffers' => function () use ($at) {
        $shift = ['start' => $at('2026-12-10 14:00'), 'end' => $at('2026-12-10 22:00')];
        $trip = fn ($s, $e) => ['start' => $at("2026-12-10 $s"), 'end' => $at("2026-12-10 $e")];
        // Trips with buffers cover 14:00-21:45: only 15 minutes left.
        assert_false(AssignmentService::hasBreak($shift, [$trip('14:00', '17:30'), $trip('18:00', '21:15')]), '15 min');
        // Covered 14:00-21:40: 20 minutes left at the end.
        assert_true(AssignmentService::hasBreak($shift, [$trip('14:00', '17:30'), $trip('18:00', '21:10')]), '20 min');
    },
    'M2 a Stopped driver is never offered; a cab in Maintenance gets the reserve cab' => function () use ($eligible, $svc) {
        with_rollback(function () use ($eligible, $svc) {
            Database::query("UPDATE drivers SET status = 'stopped' WHERE driver_id = 10");
            $b = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60]);
            assert_same([7], $eligible($b));
            // Saloon 1 (drivers 1-3) in Maintenance: the reserve saloon LR19 GHJ is lent.
            Database::query("UPDATE vehicles SET status = 'maintenance' WHERE vehicle_id = 1");
            $s = make_booking(['type_code' => 'SALOON', 'pickup_at' => '2026-12-10 09:00:00', 'duration_minutes' => 60]);
            foreach ($svc->candidates(Booking::find($s)) as $c) {
                if ((int) $c['driver']['driver_id'] === 1) {
                    assert_true($c['eligible'], $c['reason']);
                    assert_same(7, $c['vehicle']['vehicle_id']);
                }
            }
        });
    },
    'US-28 assigning sets Driver Assigned and writes the audit log (M5)' => function () use ($svc) {
        with_rollback(function () use ($svc) {
            $b = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60]);
            $r = $svc->assign($b, 7, 3);
            assert_true($r['ok'], $r['message']);
            $row = Booking::find($b);
            assert_same('driver_assigned', $row['status']);
            assert_same(4, (int) $row['vehicle_id']);
            assert_same(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE entity_id = ? AND action = 'driver_assigned'", [$b]));
            $again = $svc->assign(make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:30:00', 'duration_minutes' => 30]), 7, 3);
            assert_false($again['ok'], 'clash refused');
        });
    },
];
