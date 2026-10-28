<?php
declare(strict_types=1);

use App\Services\DispatchQueue;

$row = fn (string $ref, string $at, string $channel) => ['booking_ref' => $ref, 'pickup_at' => "2026-12-10 $at:00", 'channel' => $channel];
$refs = fn (array $rows) => implode(',', array_column($rows, 'booking_ref'));
$now = new DateTimeImmutable('2026-12-09 12:00:00');

return [
    'H1 pickups within 15 minutes: the online booking comes first' => function () use ($row, $refs) {
        $q = DispatchQueue::order([$row('P1', '10:00', 'phone'), $row('O1', '10:15', 'online')]);
        assert_same('O1,P1', $refs($q));
    },
    'H1 more than 15 minutes apart: the earlier pickup comes first' => function () use ($row, $refs) {
        $q = DispatchQueue::order([$row('P1', '10:00', 'phone'), $row('O1', '10:16', 'online')]);
        assert_same('P1,O1', $refs($q));
    },
    'H3 advance booking: assign at the latest 24 hours before pickup' => function () use ($now) {
        $d = DispatchQueue::deadline(['pickup_at' => '2026-12-12 10:00:00', 'created_at' => '2026-12-01 09:00:00', 'booking_type' => 'advance'], $now);
        assert_same('2026-12-11 10:00', $d['due']->format('Y-m-d H:i'));
        assert_same('info', $d['class']);
    },
    'H3 booked within 24 hours or ASAP: assign now' => function () use ($now) {
        $d = DispatchQueue::deadline(['pickup_at' => '2026-12-09 20:00:00', 'created_at' => '2026-12-09 11:00:00', 'booking_type' => 'advance'], $now);
        assert_same('Assign now', $d['label']);
        $d = DispatchQueue::deadline(['pickup_at' => '2026-12-09 12:15:00', 'created_at' => '2026-12-09 12:00:00', 'booking_type' => 'asap'], $now);
        assert_same('err', $d['class']);
    },
];
