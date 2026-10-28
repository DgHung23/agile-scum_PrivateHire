<?php use App\Models\Booking; ?>
<div class="spread">
    <h1>Dispatch queue</h1>
    <span class="muted">Updated <?= e($now->format('H:i')) ?> · refreshes every 30 seconds</span>
</div>
<p class="hint">Confirmed bookings without a driver, by pickup time. When two pickups are no more than 15 minutes apart, the online booking comes first (H1).</p>
<?php if (!$rows): ?>
    <div class="alert success">Every confirmed booking has a driver.</div>
<?php else: ?>
    <table class="data">
        <thead><tr><th>#</th><th>Reference</th><th>Pickup time</th><th>Pickup</th><th>Service</th><th>Cab</th><th>Channel</th><th>Deadline</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $r): ?>
            <tr class="<?= $r['deadline']['class'] === 'err' ? 'late' : '' ?>">
                <td><?= $i + 1 ?></td>
                <td><b><?= e($r['booking_ref']) ?></b></td>
                <td><?= $r['booking_type'] === 'asap' ? '<span class="badge err">ASAP</span> ' : '' ?><?= e(dt($r['pickup_at'], 'D j M H:i')) ?></td>
                <td><?= e($r['pickup_address']) ?><?= $r['flight_number'] ? '<br><span class="hint">Flight ' . e($r['flight_number']) . ($r['meet_and_greet'] ? ', meet &amp; greet' : '') . '</span>' : '' ?></td>
                <td><?= e(Booking::serviceLabel($r)) ?><?= $r['hire_days'] ? ' (' . e(rtrim(rtrim($r['hire_days'], '0'), '.')) . ' d)' : '' ?></td>
                <td><?= e($r['cab_name']) ?></td>
                <td><span class="badge <?= $r['channel'] === 'online' ? 'online' : '' ?>"><?= e(ucfirst(str_replace('_', '-', $r['channel']))) ?></span></td>
                <td><span class="badge <?= e($r['deadline']['class']) ?>"><?= e($r['deadline']['label']) ?></span></td>
                <td><?= \App\Core\View::partial('control/queue_actions', ['r' => $r]) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
