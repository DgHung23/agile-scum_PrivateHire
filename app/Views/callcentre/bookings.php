<?php
use App\Core\Money;
use App\Models\Booking;
?>
<p><a href="<?= e(url('/callcentre/customers/' . $customer['customer_id'])) ?>">← <?= e($customer['full_name']) ?></a></p>
<div class="spread">
    <h1>Bookings of <?= e($customer['full_name']) ?></h1>
    <form method="get" action="<?= e(url('/callcentre/customers/' . $customer['customer_id'] . '/bookings')) ?>" class="row">
        <input type="text" name="ref" placeholder="Booking reference" style="max-width:200px;text-transform:uppercase">
        <button class="btn secondary small">Find</button>
    </form>
</div>
<?php if (!$bookings): ?>
    <p class="muted">No bookings yet.</p>
<?php else: ?>
    <table class="data">
        <thead><tr><th>Reference</th><th>Date</th><th>Time</th><th>Route</th><th>Status</th><th>Price</th><th>Channel</th></tr></thead>
        <tbody>
        <?php foreach ($bookings as $b): ?>
            <tr>
                <td><a href="<?= e(url('/callcentre/bookings/' . $b['booking_ref'])) ?>"><b><?= e($b['booking_ref']) ?></b></a></td>
                <td><?= e(dt($b['pickup_at'], 'D j M Y')) ?></td>
                <td><?= e(dt($b['pickup_at'], 'H:i')) ?></td>
                <td><?= e($b['pickup_address']) ?> → <?= !empty($b['via_address']) ? e($b['via_address']) . ' → ' : '' ?><?= e($b['service_type'] === 'daily_hire' ? $b['planned_itinerary'] : $b['dropoff_address']) ?></td>
                <td><span class="badge <?= ['completed' => 'ok', 'cancelled' => 'err', 'no_show' => 'err'][$b['status']] ?? 'info' ?>"><?= e(Booking::STATUS_LABELS[$b['status']]) ?></span></td>
                <td><?= money(Money::toPence($b['total_amount'])) ?></td>
                <td><?= e(ucfirst(str_replace('_', '-', $b['channel']))) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
