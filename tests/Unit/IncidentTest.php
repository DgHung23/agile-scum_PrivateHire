<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Services\IncidentService;

require_once dirname(__DIR__) . '/fixtures.php';

$trip = fn (string $status, array $over = []) => make_booking($over + ['status' => $status, 'driver_id' => 1, 'vehicle_id' => 1, 'pickup_at' => '2026-12-10 15:00:00']);

return [
    'H10 a driver or vehicle incident can be reported before Arrived' => function () use ($trip) {
        with_rollback(function () use ($trip) {
            Clock::setFixed(new DateTimeImmutable('2026-12-10 14:00:00'));
            foreach (['driver_assigned' => ['driver', 'Sudden illness'], 'en_route' => ['vehicle', 'Breakdown']] as $status => [$group, $reason]) {
                $id = $trip($status);
                $r = IncidentService::report(1, $id, $group, $reason, 11);
                assert_true($r['ok'], $status . ': ' . $r['message']);
                $row = Database::one('SELECT * FROM incidents WHERE incident_id = ?', [$r['incident_id']]);
                assert_same([$group, $reason, $status, 1], [$row['incident_group'], $row['reason'], $row['booking_status_at_report'], (int) $row['vehicle_id']]);
            }
        });
    },
    'H10 a customer incident only from Arrived' => function () use ($trip) {
        with_rollback(function () use ($trip) {
            Clock::setFixed(new DateTimeImmutable('2026-12-10 14:00:00'));
            foreach (['driver_assigned', 'en_route'] as $status) {
                $r = IncidentService::report(1, $trip($status), 'customer', 'Harassment', 11);
                assert_false($r['ok'], $status);
            }
            foreach (['arrived', 'on_board'] as $status) {
                $r = IncidentService::report(1, $trip($status), 'customer', 'Harassment', 11);
                assert_true($r['ok'], $status . ': ' . $r['message']);
            }
            assert_same([['driver', 'vehicle'], ['driver', 'vehicle', 'customer']], [IncidentService::groupsFor('en_route'), IncidentService::groupsFor('arrived')]);
        });
    },
    'H10 a reason must belong to its group; a trip can only be reported by its own driver' => function () use ($trip) {
        with_rollback(function () use ($trip) {
            $id = $trip('arrived');
            assert_false(IncidentService::report(1, $id, 'vehicle', 'Harassment', 11)['ok'], 'wrong group');
            assert_false(IncidentService::report(1, $id, 'moon', 'Breakdown', 11)['ok'], 'unknown group');
            assert_false(IncidentService::report(2, $id, 'vehicle', 'Breakdown', 12)['ok'], 'another driver');
            assert_false(IncidentService::report(1, $trip('completed'), 'vehicle', 'Breakdown', 11)['ok'], 'finished trip');
            assert_same(0, (int) Database::value('SELECT COUNT(*) FROM incidents'));
        });
    },
    'H10 every report is logged and counted for the driver; a second open report is refused' => function () use ($trip) {
        with_rollback(function () use ($trip) {
            Clock::setFixed(new DateTimeImmutable('2026-12-10 14:00:00'));
            $a = $trip('en_route');
            $b = $trip('en_route');
            $r = IncidentService::report(1, $a, 'vehicle', 'Breakdown', 11);
            assert_true($r['ok']);
            assert_false(IncidentService::report(1, $a, 'driver', 'Sudden illness', 11)['ok'], 'already open');
            assert_true(IncidentService::report(1, $b, 'driver', 'Sudden illness', 11)['ok']);
            assert_same([1 => 2], IncidentService::countsByDriver());
            assert_same(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'incident_reported' AND entity_id = ? AND actor_staff_id = 11", [$r['incident_id']]));
            assert_same(2, count(IncidentService::open()));
        });
    },
];
