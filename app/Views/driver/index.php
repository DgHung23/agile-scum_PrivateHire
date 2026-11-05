<?php use App\Services\ShiftCalendar; use App\Core\View; ?>
<div class="card">
    <div class="spread">
        <b><?= e($driver['full_name']) ?></b>
        <span class="badge <?= $status === 'On shift' ? 'ok' : 'info' ?>"><?= e($status) ?></span>
    </div>
    <div class="hint"><?= e(ShiftCalendar::label($driver['fixed_shift'])) ?> · day off <?= e(ShiftCalendar::DAYS[(int) $driver['weekly_day_off']]) ?></div>
    <?php if ($driver['registration_no']): ?>
        <div class="hint">Cab: <?= e($driver['colour'] . ' ' . $driver['make'] . ' ' . $driver['model'] . ' · ' . $driver['registration_no']) ?></div>
    <?php endif; ?>
</div>

<h2>Today</h2>
<?php if (!$today): ?><p class="muted">No trips for today.</p><?php endif; ?>
<?php foreach ($today as $t): ?><?= View::partial('driver/trip_card', ['t' => $t]) ?><?php endforeach; ?>

<h2>Upcoming</h2>
<?php if (!$upcoming): ?><p class="muted">No upcoming trips yet. Control Centre assigns trips to you.</p><?php endif; ?>
<?php foreach ($upcoming as $t): ?><?= View::partial('driver/trip_card', ['t' => $t]) ?><?php endforeach; ?>

<?php if ($done): ?>
    <h2>Done today</h2>
    <?php foreach ($done as $t): ?><?= View::partial('driver/trip_card', ['t' => $t]) ?><?php endforeach; ?>
<?php endif; ?>

<h2>My schedule</h2>
<table class="data">
    <?php foreach ($schedule as $s): ?>
        <tr>
            <td><?= e($s['date']->format('D j M')) ?></td>
            <td><?= $s['off'] ? '<span class="badge">Day off</span>' : e(ShiftCalendar::label($driver['fixed_shift'])) ?></td>
        </tr>
    <?php endforeach; ?>
</table>
