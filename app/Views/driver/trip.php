<?php
use App\Models\Booking;
use App\Services\FlightService;
$note = FlightService::driverNote($t);
?>
<p><a href="<?= e(url('/driver')) ?>">← My trips</a></p>
<div class="card">
    <div class="spread">
        <h1 style="margin:0"><?= e($t['booking_ref']) ?></h1>
        <span class="badge info"><?= e(Booking::STATUS_LABELS[$t['status']]) ?></span>
    </div>
    <?php if ($note): ?><div class="note-box" style="margin:.6rem 0"><b><?= e($note) ?></b></div><?php endif; ?>
    <dl class="kv">
        <dt>Pickup</dt><dd><?= e(dt($t['pickup_at'])) ?><?= $t['booking_type'] === 'asap' ? ' (ASAP)' : '' ?></dd>
        <dt>From</dt><dd><?= e($t['pickup_address']) ?></dd>
        <?php if ($t['service_type'] === 'daily_hire'): ?>
            <dt>Planned route</dt><dd><?= e($t['planned_itinerary']) ?></dd>
            <dt>Hire</dt><dd><?= e(rtrim(rtrim($t['hire_days'], '0'), '.')) ?> day(s), <?= $t['daily_hire_type'] === 'away' ? 'trip away' : 'in London' ?>, <?= e($t['planned_miles']) ?> planned miles</dd>
        <?php else: ?>
            <?php if (!empty($t['via_address'])): ?><dt>Extra stop</dt><dd><?= e($t['via_address']) ?></dd><?php endif; ?>
            <dt>To</dt><dd><?= e($t['dropoff_address']) ?></dd>
        <?php endif; ?>
        <?php if ($t['flight_number']): ?><dt>Flight</dt><dd><?= e($t['flight_number']) ?><?= $t['actual_landing_at'] ? ', landed ' . e(dt($t['actual_landing_at'], 'H:i')) : '' ?></dd><?php endif; ?>
        <dt>Service</dt><dd><?= e(Booking::serviceLabel($t)) ?>, <?= e($t['cab_name']) ?></dd>
        <dt>Passengers</dt><dd><?= (int) $t['passengers'] ?></dd>
        <dt>Customer</dt><dd><?= e($t['customer_name']) ?><br><a href="tel:<?= e($t['customer_mobile']) ?>"><?= e($t['customer_mobile']) ?></a></dd>
        <dt>Payment</dt><dd><?= $t['payment_option'] === 'pay_driver' ? 'Collect ' . money(\App\Core\Money::toPence($t['total_amount'])) . ' + any waiting fee' : 'Prepaid' ?></dd>
    </dl>
</div>
<?= \App\Core\View::partial('driver/trip_actions', ['t' => $t, 'now' => $now]) ?>
