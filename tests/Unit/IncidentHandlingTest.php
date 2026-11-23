<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Models\Booking;
use App\Services\CardPayment;
use App\Services\IncidentHandling;
use App\Services\IncidentService;
use App\Services\PaymentPolicy;

require_once dirname(__DIR__) . '/fixtures.php';

// Thursday 10 Dec 2026, afternoon MPV drivers: 7 Michael Green (cab 4) and 10 Emma Clarke.
$trip = fn (array $over = []) => make_booking($over + ['type_code' => 'MPV', 'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 60, 'driver_id' => 7, 'vehicle_id' => 4, 'status' => 'en_route']);
$at = fn (string $s) => Clock::setFixed(new DateTimeImmutable("2026-12-10 $s"));

return [
    'H10 a driver incident: a replacement driver takes the trip at the same price and the customer gets G3 again' => function () use ($trip, $at) {
        with_rollback(function () use ($trip, $at) {
            $at('14:30');
            $id = $trip();
            $inc = IncidentService::report(7, $id, 'driver', 'Sudden illness', 17)['incident_id'];
            $names = array_map(fn ($c) => (int) $c['driver']['driver_id'], array_filter(IncidentHandling::candidates($inc), fn ($c) => $c['eligible']));
            assert_false(in_array(7, $names, true), 'the sick driver is not offered');
            assert_true(in_array(10, $names, true), 'driver 10 is offered');
            $before = Booking::find($id)['total_amount'];
            $r = IncidentHandling::replace($inc, 10, 3);
            assert_true($r['ok'], $r['message']);
            $b = Booking::find($id);
            assert_same([10, 'driver_assigned', $before], [(int) $b['driver_id'], $b['status'], $b['total_amount']]);
            assert_same('replaced', Database::value('SELECT resolution FROM incidents WHERE incident_id = ?', [$inc]));
            assert_true((int) Database::value("SELECT COUNT(*) FROM notifications WHERE booking_id = ? AND type = 'driver_details'", [$id]) >= 1, 'G3 sent again');
            assert_same(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'incident_replaced' AND entity_id = ? AND actor_staff_id = 3", [$inc]));
        });
    },
    'H10, M2 a breakdown puts the cab into Maintenance at once; a driver who cannot take the trip is refused' => function () use ($trip, $at) {
        with_rollback(function () use ($trip, $at) {
            $at('14:30');
            IncidentService::report(7, $trip(), 'vehicle', 'Breakdown', 17);
            assert_same('maintenance', Database::value('SELECT status FROM vehicles WHERE vehicle_id = 4'));
            $accident = IncidentService::report(10, $trip(['driver_id' => 10, 'vehicle_id' => 5, 'pickup_at' => '2026-12-10 18:00:00']), 'vehicle', 'Accident', 20)['incident_id'];
            assert_same('active', Database::value('SELECT status FROM vehicles WHERE vehicle_id = 5'), 'only a breakdown');
            $r = IncidentHandling::replace($accident, 1, 3);
            assert_false($r['ok'], 'a morning driver cannot take an afternoon trip');
            assert_same('en_route', Database::value('SELECT status FROM bookings WHERE booking_id = (SELECT booking_id FROM incidents WHERE incident_id = ?)', [$accident]), 'trip untouched');
            assert_same(null, Database::value('SELECT resolution FROM incidents WHERE incident_id = ?', [$accident]));
        });
    },
    'H10, F9 a customer incident ends the trip with no refund; an uncollected pay-the-driver fare becomes a balance' => function () use ($trip, $at) {
        with_rollback(function () use ($trip, $at) {
            $at('15:10');
            $id = $trip(['status' => 'arrived', 'payment_option' => 'pay_driver', 'customer_id' => 2, 'total_amount' => '40.00']);
            $inc = IncidentService::report(7, $id, 'customer', 'Harassment', 17)['incident_id'];
            $r = IncidentHandling::closeCustomerIncident($inc, 3);
            assert_true($r['ok'], $r['message']);
            assert_same('completed', Booking::find($id)['status']);
            assert_same(4000, PaymentPolicy::owed(2));
            assert_same('disruptive', Database::value('SELECT reason FROM outstanding_balances WHERE booking_id = ?', [$id]));
            assert_same('2026-12-12 15:10:00', Database::value('SELECT evidence_due_at FROM incidents WHERE incident_id = ?', [$inc]));
            assert_same(1, count(IncidentHandling::forCustomer(2)), 'on the profile (L6)');
            assert_false(IncidentHandling::closeCustomerIncident($inc, 3)['ok'], 'only once');
        });
    },
    'M6 evidence attached within 48 hours keeps the balance' => function () use ($trip, $at) {
        with_rollback(function () use ($trip, $at) {
            $at('15:10');
            $id = $trip(['status' => 'arrived', 'payment_option' => 'pay_driver', 'customer_id' => 2, 'total_amount' => '40.00']);
            $inc = IncidentService::report(7, $id, 'customer', 'Disruptive behaviour', 17)['incident_id'];
            IncidentHandling::closeCustomerIncident($inc, 3);
            assert_false(IncidentHandling::attachEvidence($inc, '   ', 3)['ok'], 'empty reference');
            Clock::setFixed(new DateTimeImmutable('2026-12-12 15:00:00'));
            assert_true(IncidentHandling::attachEvidence($inc, 'dashcam-PH-0012.mp4', 3)['ok']);
            Clock::setFixed(new DateTimeImmutable('2026-12-14 09:00:00'));
            assert_same(0, IncidentHandling::expireEvidence(Clock::now()));
            assert_same(4000, PaymentPolicy::owed(2));
            assert_same('completed', Booking::find($id)['status']);
        });
    },
    'M6 no evidence after 48 hours: the customer is refunded in full as if the company had cancelled' => function () use ($trip, $at) {
        with_rollback(function () use ($trip, $at) {
            $at('15:10');
            $prepaid = $trip(['status' => 'arrived', 'payment_option' => 'prepay', 'payment_method' => 'card', 'total_amount' => '40.00']);
            CardPayment::recordPayment($prepaid, null, 'fare', 4000, 'succeeded', 'ch_test');
            $owing = $trip(['status' => 'arrived', 'payment_option' => 'pay_driver', 'customer_id' => 2, 'total_amount' => '25.00', 'driver_id' => 10, 'vehicle_id' => 5]);
            $a = IncidentService::report(7, $prepaid, 'customer', 'Harassment', 17)['incident_id'];
            $b = IncidentService::report(10, $owing, 'customer', 'Harassment', 20)['incident_id'];
            IncidentHandling::closeCustomerIncident($a, 3);
            IncidentHandling::closeCustomerIncident($b, 3);
            assert_same(2500, PaymentPolicy::owed(2));
            Clock::setFixed(new DateTimeImmutable('2026-12-12 15:11:00'));
            assert_same(2, IncidentHandling::expireEvidence(Clock::now()));
            $p = Booking::find($prepaid);
            assert_same(['cancelled', 'company'], [$p['status'], $p['cancelled_by']]);
            assert_same('40.00', Database::value("SELECT amount FROM payments WHERE booking_id = ? AND direction = 'refund' AND status = 'succeeded'", [$prepaid]));
            assert_same(0, PaymentPolicy::owed(2), 'the balance is waived');
            assert_same('waived', Database::value('SELECT status FROM outstanding_balances WHERE booking_id = ?', [$owing]));
            assert_same('refunded_no_evidence', Database::value('SELECT resolution FROM incidents WHERE incident_id = ?', [$a]));
            assert_false(IncidentHandling::attachEvidence($a, 'late.mp4', 3)['ok'], 'too late');
        });
    },
];
