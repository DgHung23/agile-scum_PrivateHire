<?php
declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Models\Booking;
use App\Services\AmendmentService;
use App\Services\BookingService;
use App\Services\QuoteService;

require_once dirname(__DIR__) . '/fixtures.php';

$now = new DateTimeImmutable('2026-12-10 12:00:00');
$form = fn (array $over = []) => array_merge([
    'service' => 'standard', 'pickup_place_id' => 1, 'dropoff_place_id' => 2, 'when' => 'advance',
    'date' => '2026-12-17', 'time' => '15:00', 'passengers' => 2, 'cab_type' => 'MPV',
], $over);
$book = function () use ($now, $form) {
    Clock::setFixed($now);
    $draft = (new QuoteService())->build($form(), false, $now)['draft'];
    $r = (new BookingService())->create($draft, 1, ['channel' => 'phone', 'staff_id' => 2, 'notify_channel' => 'sms', 'payment_option' => 'pay_driver']);
    assert_true($r['ok'], $r['message']);
    return $r['booking_id'];
};

return [
    'I10, M5 a reason is required before the amendment is saved' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book();
            foreach (['', '   '] as $blank) {
                $r = (new AmendmentService())->amendForStaff($id, $form(['passengers' => 1]), 2, $blank);
                assert_false($r['ok'], 'blank reason');
                assert_true(isset($r['errors']['reason']), 'the message is for the reason field');
            }
            assert_same(2, (int) Booking::find($id)['passengers'], 'nothing saved');
            assert_same(0, (int) Database::value('SELECT COUNT(*) FROM booking_changes WHERE booking_id = ?', [$id]));
        });
    },
    'I10, M5 the reason is stored with the staff member and the time, in the change record and the audit log' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book();
            $r = (new AmendmentService())->amendForStaff($id, $form(['passengers' => 1]), 2, 'Caller travels alone');
            assert_true($r['ok'], $r['message']);
            $c = Database::one('SELECT * FROM booking_changes WHERE booking_id = ?', [$id]);
            assert_same(['staff_amend', 2, 'Caller travels alone', '2026-12-10 12:00:00'], [$c['change_type'], (int) $c['changed_by_staff_id'], $c['reason'], $c['created_at']]);
            $a = Database::one("SELECT * FROM audit_logs WHERE action = 'booking_amended' AND entity_id = ?", [$id]);
            assert_same([2, 'Caller travels alone'], [(int) $a['actor_staff_id'], $a['reason']]);
        });
    },
    'I7 staff are held to the same rules as the customer: no time change within 24 hours; En Route only the destination' => function () use ($book, $form) {
        with_rollback(function () use ($book, $form) {
            $id = $book();
            Clock::setFixed(new DateTimeImmutable('2026-12-16 16:00:00'));
            $late = (new AmendmentService())->amendForStaff($id, $form(['time' => '17:00']), 2, 'Caller asked to move the time');
            assert_false($late['ok'], 'inside 24 hours');
            assert_same('2026-12-17 15:00:00', Booking::find($id)['pickup_at']);
            Database::query("UPDATE bookings SET status = 'en_route', driver_id = 7, vehicle_id = 4 WHERE booking_id = ?", [$id]);
            $pickup = (new AmendmentService())->amendForStaff($id, $form(['pickup_place_id' => 4]), 2, 'Caller is somewhere else');
            assert_false($pickup['ok'], 'pickup of an En Route trip');
            assert_true(str_contains($pickup['errors']['pickup_place_id'], 'Please call us'));
            assert_true((new AmendmentService())->amendForStaff($id, $form(['dropoff_place_id' => 4]), 2, 'New destination')['ok'], 'destination');
        });
    },
];
