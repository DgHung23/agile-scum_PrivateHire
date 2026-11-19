<?php
use App\Core\Money;
use App\Models\Booking;

$badge = fn (string $s) => ['completed' => 'ok', 'cancelled' => 'err', 'no_show' => 'err'][$s] ?? 'info';
$table = function (array $rows) use ($badge) {
    if (!$rows) {
        return '<p class="muted">None.</p>';
    }
    $html = '<table class="data"><thead><tr><th>Reference</th><th>Date</th><th>Time</th><th>Pickup</th><th>Destination</th><th>Status</th><th>Price</th></tr></thead><tbody>';
    foreach ($rows as $b) {
        $html .= '<tr>'
            . '<td><a href="' . e(url('/my/bookings/' . $b['booking_ref'])) . '"><b>' . e($b['booking_ref']) . '</b></a>' . ($b['channel'] !== 'online' ? ' <span class="hint">by phone</span>' : '') . '</td>'
            . '<td>' . e(dt($b['pickup_at'], 'D j M Y')) . '</td>'
            . '<td>' . e(dt($b['pickup_at'], 'H:i')) . '</td>'
            . '<td>' . e($b['pickup_address']) . '</td>'
            . '<td>' . e($b['service_type'] === 'daily_hire' ? 'Daily hire: ' . $b['planned_itinerary'] : $b['dropoff_address']) . '</td>'
            . '<td><span class="badge ' . $badge($b['status']) . '">' . e(Booking::STATUS_LABELS[$b['status']]) . '</span></td>'
            . '<td>' . money(Money::toPence($b['total_amount'])) . '</td>'
            . '</tr>';
    }
    return $html . '</tbody></table>';
};
?>
<?= \App\Core\View::partial('partials/balance_notice', ['owed' => $owed]) ?>
<div class="spread">
    <h1>My bookings</h1>
    <a class="btn accent" href="<?= e(url('/quote')) ?>">Book a ride</a>
</div>
<h2>Upcoming</h2>
<?= $table($upcoming) ?>
<h2>Past</h2>
<?= $table($past) ?>
