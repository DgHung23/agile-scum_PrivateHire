<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Models\Booking;
use App\Services\CancellationService;

require_once dirname(__DIR__) . '/fixtures.php';

return [
    'I10 staff cancel under the customer rules, with staff member, time and reason' => function () {
        with_rollback(function () {
            $id = make_booking(['channel' => 'phone', 'notify_channel' => 'sms']);
            Clock::setFixed(new DateTimeImmutable('2026-12-10 14:15:00'));
            $r = (new CancellationService())->cancel($id, 'staff', 2, 'Customer no longer needs the ride');
            assert_true($r['ok'], $r['message']);
            $b = Booking::find($id);
            assert_same(['staff', 2, 'Customer no longer needs the ride', '2026-12-10 14:15:00'], [$b['cancelled_by'], (int) $b['cancelled_by_staff_id'], $b['cancel_reason'], $b['cancelled_at']]);
            // Same £5 fee as the customer would pay: staff cannot waive it (W-04).
            assert_same('5.00', Database::value("SELECT amount FROM outstanding_balances WHERE booking_id = ?", [$id]));
            assert_same('Customer no longer needs the ride', Database::value("SELECT reason FROM audit_logs WHERE action = 'booking_cancelled' AND entity_id = ? AND actor_staff_id = 2", [$id]));
        });
    },
];
