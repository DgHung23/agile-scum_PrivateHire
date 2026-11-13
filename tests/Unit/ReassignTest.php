<?php
declare(strict_types=1);

use App\Core\Database;
use App\Models\Booking;
use App\Services\AssignmentService;
use App\Services\ReassignAlerts;

require_once dirname(__DIR__) . '/fixtures.php';

$now = new DateTimeImmutable('2026-12-09 12:00:00');

return [
    'US-29 a Stopped driver or a changed day off raises an alert' => function () use ($now) {
        with_rollback(function () use ($now) {
            $a = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60, 'driver_id' => 7, 'vehicle_id' => 4, 'status' => 'driver_assigned']);
            assert_same(0, count(ReassignAlerts::all($now)), 'no alert while eligible');
            Database::query('UPDATE drivers SET weekly_day_off = 4 WHERE driver_id = 7');
            $alerts = ReassignAlerts::all($now);
            assert_same(1, count($alerts));
            assert_same($a, (int) $alerts[0]['booking']['booking_id']);
            Database::query("UPDATE drivers SET weekly_day_off = 6, status = 'stopped' WHERE driver_id = 7");
            assert_same('The driver is Stopped', ReassignAlerts::all($now)[0]['reason']);
        });
    },
    'US-29 the new driver passes the US-28 checks; the change is logged with its reason' => function () {
        with_rollback(function () {
            $id = make_booking(['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60, 'driver_id' => 7, 'vehicle_id' => 4, 'status' => 'driver_assigned']);
            $svc = new AssignmentService();
            assert_false($svc->assign($id, 8, 3, 'driver_reassigned', 'x')['ok'], 'morning driver refused');
            $r = $svc->assign($id, 10, 3, 'driver_reassigned', 'Cab in Maintenance');
            assert_true($r['ok'], $r['message']);
            assert_same(10, (int) Booking::find($id)['driver_id']);
            assert_same('Cab in Maintenance', Database::value("SELECT reason FROM audit_logs WHERE action = 'driver_reassigned' AND entity_id = ?", [$id]));
            assert_same(1, (int) Database::value("SELECT COUNT(*) FROM notifications WHERE booking_id = ? AND type = 'driver_details'", [$id]));
        });
    },
];
