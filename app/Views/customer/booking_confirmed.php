<?php use App\Models\Booking; ?>
<div class="steps"><span>1 Journey</span><span>2 Quote</span><span>3 Book</span><span class="on">4 Confirmed</span></div>
<div class="alert success"><b>Your booking is confirmed.</b> Reference <b><?= e($b['booking_ref']) ?></b></div>
<div class="card narrow">
    <dl class="kv">
        <dt>Reference</dt><dd><b><?= e($b['booking_ref']) ?></b></dd>
        <dt>Status</dt><dd><span class="badge ok"><?= e(Booking::STATUS_LABELS[$b['status']]) ?></span></dd>
        <dt>Service</dt><dd><?= e(Booking::serviceLabel($b)) ?></dd>
        <dt>Pickup</dt><dd><?= e($b['pickup_address']) ?></dd>
        <?php if ($b['service_type'] === 'daily_hire'): ?>
            <dt>Planned route</dt><dd><?= e($b['planned_itinerary']) ?></dd>
        <?php else: ?>
            <?php if (!empty($b['via_address'])): ?><dt>Extra stop</dt><dd><?= e($b['via_address']) ?></dd><?php endif; ?>
            <dt>Destination</dt><dd><?= e($b['dropoff_address']) ?></dd>
        <?php endif; ?>
        <dt>When</dt><dd><?= $b['booking_type'] === 'asap' ? 'As soon as possible – about ' . e(dt($b['pickup_at'], 'H:i')) : e(dt($b['pickup_at'])) ?></dd>
        <?php if ($b['flight_number']): ?><dt>Flight</dt><dd><?= e($b['flight_number']) ?><?= $b['meet_and_greet'] ? ', meet &amp; greet at arrivals' : '' ?></dd><?php endif; ?>
        <dt>Cab</dt><dd><?= e($b['cab_name']) ?>, <?= (int) $b['passengers'] ?> passenger(s)</dd>
        <dt>Price</dt><dd><b><?= money(\App\Core\Money::toPence($b['total_amount'])) ?></b> – <?= $b['payment_option'] === 'pay_driver' ? 'pay the driver' : 'paid' ?></dd>
    </dl>
    <p class="muted" style="margin-top:.8rem">We will send your driver's name and car details as soon as a driver is assigned.</p>
</div>
