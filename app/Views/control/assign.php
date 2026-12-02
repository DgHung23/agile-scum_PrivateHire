<?php
use App\Models\Booking;
use App\Services\ShiftCalendar;
$eligible = array_filter($candidates, fn ($c) => $c['eligible']);
$others = array_filter($candidates, fn ($c) => !$c['eligible']);
?>
<p><a href="<?= e(url('/control/queue')) ?>">← Dispatch queue</a></p>
<h1><?= $b['driver_id'] ? 'Change driver' : 'Assign driver' ?> – <?= e($b['booking_ref']) ?></h1>
<div class="grid grid-2">
    <div class="card">
        <dl class="kv">
            <dt>Pickup</dt><dd><?= e(dt($b['pickup_at'])) ?><?= $b['booking_type'] === 'asap' ? ' <span class="badge err">ASAP</span>' : '' ?></dd>
            <dt>From</dt><dd><?= e($b['pickup_address']) ?></dd>
            <?php if (!empty($b['via_address'])): ?><dt>Extra stop</dt><dd><?= e($b['via_address']) ?></dd><?php endif; ?>
            <dt><?= $b['service_type'] === 'daily_hire' ? 'Route' : 'To' ?></dt><dd><?= e($b['service_type'] === 'daily_hire' ? $b['planned_itinerary'] : $b['dropoff_address']) ?></dd>
            <dt>Service</dt><dd><?= e(Booking::serviceLabel($b)) ?><?= $b['hire_days'] ? ', ' . e(rtrim(rtrim($b['hire_days'], '0'), '.')) . ' day(s)' : '' ?> · about <?= (int) $b['duration_minutes'] ?> min</dd>
            <dt>Cab</dt><dd><?= e($b['cab_name']) ?>, <?= (int) $b['passengers'] ?> passenger(s)</dd>
            <dt>Channel</dt><dd><?= e(ucfirst(str_replace('_', '-', $b['channel']))) ?></dd>
            <dt>Deadline</dt><dd><span class="badge <?= e($deadline['class']) ?>"><?= e($deadline['label']) ?></span></dd>
        </dl>
    </div>
    <div>
        <form method="post" action="<?= e(url('/control/bookings/' . $b['booking_id'] . '/assign')) ?>" class="card">
            <?= csrf_field() ?>
            <h2>Eligible drivers</h2>
            <p class="hint">Working, on shift for the whole trip, 30 minutes clear of other trips, a 20-minute break still left, Active cab of the right type (H2, H11, M2).</p>
            <?php if (!$eligible): ?>
                <div class="alert warn">No driver can take this trip.</div>
            <?php endif; ?>
            <?php foreach ($eligible as $c): $d = $c['driver']; $v = $c['vehicle']; ?>
                <label class="check">
                    <input type="radio" name="driver_id" value="<?= (int) $d['driver_id'] ?>" <?= (int) $b['driver_id'] === (int) $d['driver_id'] ? 'checked' : '' ?>>
                    <span><b><?= e($d['full_name']) ?></b> – <?= e(ShiftCalendar::label($d['fixed_shift'])) ?><br>
                    <span class="hint"><?= e($v['colour'] . ' ' . $v['make'] . ' ' . $v['model'] . ' · ' . $v['registration_no']) ?><?= $v['reserve'] ? ' (reserve cab)' : '' ?></span></span>
                </label>
            <?php endforeach; ?>
            <?= error_for('driver_id') ?>
            <?php if ($b['driver_id'] && $eligible): ?>
                <label for="reason">Reason for the reassignment</label>
                <select id="reason" name="reason">
                    <option value="">Choose…</option>
                    <?php foreach (['Driver no longer on shift (day off or shift change)', 'Flight delay moved the pickup past the shift', 'Cab in Maintenance', 'Driver Stopped', 'Driver reported an incident or is unwell', 'Other'] as $r): ?>
                        <option <?= old('reason') === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= error_for('reason') ?>
            <?php endif; ?>
            <?php if ($eligible): ?>
                <button class="btn" style="margin-top:.8rem"><?= $b['driver_id'] ? 'Reassign' : 'Assign' ?></button>
            <?php endif; ?>
        </form>
        <?php if ($others): ?>
            <details class="card">
                <summary>Drivers who cannot take it (<?= count($others) ?>)</summary>
                <table class="data">
                    <?php foreach ($others as $c): ?>
                        <tr><td><?= e($c['driver']['full_name']) ?></td><td class="muted"><?= e($c['reason']) ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </details>
        <?php endif; ?>
    </div>
</div>
