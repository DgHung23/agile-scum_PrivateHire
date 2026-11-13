<?php use App\Models\Booking; ?>
<h1>Reassign alerts</h1>
<p class="hint">Assigned trips whose driver can no longer take them: a day off or shift change, a flight delay past the shift, a cab in Maintenance or a Stopped driver (H3, H11, C6, I7). Online bookings come first when there are not enough drivers (H3).</p>
<?php if (!$alerts): ?>
    <div class="alert success">Every assigned driver can still take their trips.</div>
<?php else: ?>
    <?php usort($alerts, fn ($a, $b) => [$a['booking']['channel'] !== 'online', $a['booking']['pickup_at']] <=> [$b['booking']['channel'] !== 'online', $b['booking']['pickup_at']]); ?>
    <table class="data">
        <thead><tr><th>Reference</th><th>Pickup</th><th>Cab</th><th>Channel</th><th>Assigned driver</th><th>Problem</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($alerts as $a): $b = $a['booking']; ?>
            <tr class="late">
                <td><b><?= e($b['booking_ref']) ?></b><br><span class="hint"><?= e(Booking::serviceLabel($b)) ?></span></td>
                <td><?= e(dt($b['pickup_at'], 'D j M H:i')) ?><br><span class="hint"><?= e($b['pickup_address']) ?></span></td>
                <td><?= e($b['cab_name']) ?></td>
                <td><span class="badge <?= $b['channel'] === 'online' ? 'online' : '' ?>"><?= e(ucfirst(str_replace('_', '-', $b['channel']))) ?></span></td>
                <td><?= e($b['driver_name']) ?></td>
                <td><span class="badge err"><?= e($a['reason']) ?></span></td>
                <td><a class="btn small" href="<?= e(url('/control/bookings/' . $b['booking_id'] . '/assign')) ?>">Reassign</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
