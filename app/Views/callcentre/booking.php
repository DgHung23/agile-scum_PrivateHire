<?php
use App\Core\Money;
use App\Models\Booking;

$feeNames = ['waiting' => 'Waiting fee', 'overtime' => 'Overtime', 'extra_miles' => 'Extra miles', 'cancel' => 'Cancellation fee'];
?>
<p><a href="<?= e(url('/callcentre/customers/' . $b['customer_id'] . '/bookings')) ?>">← Bookings</a></p>
<div class="spread">
    <h1>Booking <?= e($b['booking_ref']) ?></h1>
    <span class="badge <?= ['completed' => 'ok', 'cancelled' => 'err', 'no_show' => 'err'][$b['status']] ?? 'info' ?>"><?= e(Booking::STATUS_LABELS[$b['status']]) ?></span>
</div>
<div class="grid grid-2">
    <div class="card">
        <dl class="kv">
            <dt>Service</dt><dd><?= e(Booking::serviceLabel($b)) ?> · <?= e(ucfirst(str_replace('_', '-', $b['channel']))) ?></dd>
            <dt>When</dt><dd><?= e(dt($b['pickup_at'])) ?><?= $b['booking_type'] === 'asap' ? ' (ASAP)' : '' ?></dd>
            <dt>From</dt><dd><?= e($b['pickup_address']) ?></dd>
            <?php if (!empty($b['via_address'])): ?><dt>Extra stop</dt><dd><?= e($b['via_address']) ?></dd><?php endif; ?>
            <dt><?= $b['service_type'] === 'daily_hire' ? 'Route' : 'To' ?></dt><dd><?= e($b['service_type'] === 'daily_hire' ? $b['planned_itinerary'] : $b['dropoff_address']) ?></dd>
            <?php if ($b['flight_number']): ?><dt>Flight</dt><dd><?= e($b['flight_number']) ?><?= $b['meet_and_greet'] ? ', meet &amp; greet' : '' ?></dd><?php endif; ?>
            <dt>Cab</dt><dd><?= e($b['cab_name']) ?>, <?= (int) $b['passengers'] ?> passenger(s)</dd>
            <dt>Driver</dt><dd><?= $driver ? e($driver['full_name'] . ' – ' . $driver['colour'] . ' ' . $driver['make'] . ' ' . $driver['model'] . ', ' . $driver['registration_no']) : 'Not assigned yet' ?></dd>
            <dt>Payment</dt><dd><?= $b['payment_option'] === 'pay_driver' ? 'Pay the driver' : 'Prepaid' ?></dd>
            <?php if ($b['status'] === 'cancelled'): ?>
                <dt>Cancelled</dt><dd><?= e(dt($b['cancelled_at'])) ?> by <?= e($b['cancelled_by']) ?><?= $b['cancel_reason'] ? ' – ' . e($b['cancel_reason']) : '' ?></dd>
            <?php endif; ?>
        </dl>
    </div>
    <div>
        <div class="card">
            <table class="price-table">
                <tr><td>Booked price</td><td><?= money(Money::toPence($b['total_amount'])) ?></td></tr>
                <?php foreach ($fees as $f): ?>
                    <tr><td><?= e($feeNames[$f['fee_type']] ?? $f['fee_type']) ?></td><td><?= money(Money::toPence($f['amount'])) ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>
        <div class="card">
            <h2>Actions</h2>
            <?= \App\Core\View::partial('callcentre/booking_actions', ['b' => $b]) ?>
        </div>
    </div>
</div>
