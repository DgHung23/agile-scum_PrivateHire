<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\Notifier;

require_once dirname(__DIR__) . '/fixtures.php';

$last = fn (int $bookingId) => Database::one('SELECT * FROM notifications WHERE booking_id = ? ORDER BY notification_id DESC LIMIT 1', [$bookingId]);

return [
    'G2 the confirmation has reference, pickup, destination, date, time, cab and price' => function () use ($last) {
        with_rollback(function () use ($last) {
            $id = make_booking(['notify_channel' => 'email']);
            Notifier::bookingConfirmed($id);
            $n = $last($id);
            assert_same('email', $n['channel']);
            foreach ([Database::value('SELECT booking_ref FROM bookings WHERE booking_id = ?', [$id]), 'Test pickup', 'Test destination', 'Thu 10 Dec 2026', '15:00', 'Saloon', '£15.30'] as $part) {
                assert_true(str_contains($n['body'], $part), "missing $part");
            }
        });
    },
    'B3 phone bookings get SMS even if the customer has an email' => function () use ($last) {
        with_rollback(function () use ($last) {
            $id = make_booking(['channel' => 'phone', 'notify_channel' => 'email']);
            Notifier::bookingConfirmed($id);
            assert_same('sms', $last($id)['channel']);
        });
    },
    'G3 driver details: name, registration, colour and make' => function () use ($last) {
        with_rollback(function () use ($last) {
            $id = make_booking(['driver_id' => 1, 'vehicle_id' => 1, 'status' => 'driver_assigned', 'notify_channel' => 'sms']);
            Notifier::driverDetails($id);
            $n = $last($id);
            assert_same('driver_details', $n['type']);
            foreach (['James Wilson', 'LX21 ABC', 'Silver', 'Toyota'] as $part) {
                assert_true(str_contains($n['body'], $part), "missing $part");
            }
        });
    },
];
