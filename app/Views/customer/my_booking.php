<?php
use App\Core\Money;
use App\Models\Booking;

$feeNames = ['waiting' => 'Waiting fee', 'overtime' => 'Overtime', 'extra_miles' => 'Extra miles', 'cancel' => 'Cancellation fee'];
?>
<p><a href="<?= e(url('/my/bookings')) ?>">← My bookings</a></p>
<div class="spread">
    <h1>Booking <?= e($b['booking_ref']) ?></h1>
    <span class="badge <?= ['completed' => 'ok', 'cancelled' => 'err', 'no_show' => 'err'][$b['status']] ?? 'info' ?>"><?= e(Booking::STATUS_LABELS[$b['status']]) ?></span>
</div>
<div class="grid grid-2">
    <div class="card">
        <dl class="kv">
            <dt>Service</dt><dd><?= e(Booking::serviceLabel($b)) ?><?= $b['channel'] !== 'online' ? ' (booked by phone)' : '' ?></dd>
            <dt>Pickup</dt><dd><?= e($b['pickup_address']) ?></dd>
            <?php if ($b['service_type'] === 'daily_hire'): ?>
                <dt>Planned route</dt><dd><?= e($b['planned_itinerary']) ?></dd>
                <dt>Hire</dt><dd><?= e(rtrim(rtrim($b['hire_days'], '0'), '.')) ?> day(s), <?= $b['daily_hire_type'] === 'away' ? 'trip away' : 'in London' ?></dd>
            <?php else: ?>
                <?php if (!empty($b['via_address'])): ?><dt>Extra stop</dt><dd><?= e($b['via_address']) ?></dd><?php endif; ?>
                <dt>Destination</dt><dd><?= e($b['dropoff_address']) ?></dd>
            <?php endif; ?>
            <dt>When</dt><dd><?= e(dt($b['pickup_at'])) ?><?= $b['booking_type'] === 'asap' ? ' (ASAP)' : '' ?></dd>
            <?php if ($b['flight_number']): ?><dt>Flight</dt><dd><?= e($b['flight_number']) ?><?= $b['meet_and_greet'] ? ', meet &amp; greet' : '' ?></dd><?php endif; ?>
            <dt>Cab</dt><dd><?= e($b['cab_name']) ?>, <?= (int) $b['passengers'] ?> passenger(s)</dd>
            <dt>Payment</dt><dd><?= $b['payment_option'] === 'pay_driver' ? 'Pay the driver' : 'Paid by card' ?></dd>
        </dl>
    </div>
    <div>
        <div class="card">
            <table class="price-table">
                <tr><td>Fare</td><td><?= money(Money::toPence($b['base_fare'])) ?></td></tr>
                <?php if ((float) $b['surcharges'] > 0): ?><tr><td>Fees and allowances</td><td><?= money(Money::toPence($b['surcharges'])) ?></td></tr><?php endif; ?>
                <?php if ((float) $b['online_discount'] > 0): ?><tr><td>Online discount</td><td><?= money(-Money::toPence($b['online_discount'])) ?></td></tr><?php endif; ?>
                <tr class="total"><td>Booked price</td><td><?= money(Money::toPence($b['total_amount'])) ?></td></tr>
                <?php foreach ($fees as $f): ?>
                    <tr><td><?= e($feeNames[$f['fee_type']] ?? $f['fee_type']) ?></td><td><?= money(Money::toPence($f['amount'])) ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?= \App\Core\View::partial('customer/booking_actions', ['b' => $b]) ?>
    </div>
</div>
