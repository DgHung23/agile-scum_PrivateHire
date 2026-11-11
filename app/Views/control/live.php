<?php use App\Models\Booking; ?>
<div class="spread">
    <h1>Live trips</h1>
    <span class="muted">Updated <?= e($now->format('H:i')) ?> · refreshes every 30 seconds · GPS simulated</span>
</div>
<p class="hint">Trips that are En Route, Arrived or Passenger On Board. A driver more than 10 minutes late is highlighted (I6).</p>
<?php if (!$rows): ?>
    <div class="alert info">No trips on the road right now.</div>
<?php else: ?>
    <table class="data">
        <thead><tr><th>Reference</th><th>Pickup</th><th>Driver and cab</th><th>Status</th><th>GPS position</th><th>Customer</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr class="<?= $r['late_minutes'] ? 'late' : '' ?>">
                <td><b><?= e($r['booking_ref']) ?></b><br><span class="hint"><?= e(Booking::serviceLabel($r)) ?></span></td>
                <td><?= e(dt($r['pickup_at'], 'H:i')) ?> · <?= e($r['pickup_address']) ?></td>
                <td><?= e($r['driver_name']) ?><br><span class="hint"><?= e($r['registration_no']) ?> · <?= e($r['driver_phone']) ?></span></td>
                <td>
                    <span class="badge <?= $r['status'] === 'on_board' ? 'ok' : 'info' ?>"><?= e(Booking::STATUS_LABELS[$r['status']]) ?></span>
                    <?php if ($r['late_minutes']): ?><br><span class="badge err"><?= (int) $r['late_minutes'] ?> min late</span><?php endif; ?>
                </td>
                <td>
                    <?php if ($r['gps']): ?>
                        <?= e(number_format($r['gps']['lat'], 4)) ?>, <?= e(number_format($r['gps']['lng'], 4)) ?><br>
                        <span class="hint"><?= e($r['gps']['label']) ?></span>
                    <?php else: ?>–<?php endif; ?>
                </td>
                <td><?= e($r['customer_name']) ?><br><span class="hint"><?= e($r['customer_mobile']) ?></span></td>
                <td><?= \App\Core\View::partial('control/live_actions', ['r' => $r, 'now' => $now]) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
