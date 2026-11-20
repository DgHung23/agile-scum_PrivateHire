<?php
/** US-33 status buttons for the driver's trip. Variables: $t (trip), $now. */
use App\Services\TripStatusService;

[$next, $why] = TripStatusService::nextStep($t, $now);
$leg = $t['service_type'] === 'daily_hire' ? TripStatusService::currentLeg((int) $t['booking_id']) : null;
?>
<?php if ($t['status'] === 'arrived' && ($free = TripStatusService::freeWaitingEnds($t))): ?>
    <div class="card">
        <div>Free waiting until <b><?= e($free->format('H:i')) ?></b><?= $t['flight_number'] ? ' (from landing)' : '' ?>.</div>
        <div class="hint">After that £10 for each started 15 minutes, up to <?= e(TripStatusService::extraWaitingEnds($t)->format('H:i')) ?>.</div>
    </div>
<?php endif; ?>

<?php if ($leg): ?>
    <p class="hint">Daily hire – day <?= (int) $leg['day_number'] ?> of <?= max(1, (int) $t['hire_days']) ?> (<?= e(dt($leg['leg_date'], 'D j M')) ?>).</p>
<?php endif; ?>

<?php if ($next): ?>
    <form method="post" action="<?= e(url('/driver/trips/' . $t['booking_id'] . '/status')) ?>" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="to" value="<?= e($next) ?>">
        <?php if ($next === 'completed' && $leg): ?>
            <label for="actual_miles">Miles driven today</label>
            <input type="number" step="0.1" min="0" id="actual_miles" name="actual_miles" required>
            <?= error_for('actual_miles') ?>
        <?php endif; ?>
        <button class="btn accent block" style="font-size:1.1rem;padding:.9rem">
            <?= e($next === 'completed' && $leg ? 'Complete day ' . $leg['day_number'] : TripStatusService::ACTION_LABELS[$next]) ?>
        </button>
    </form>
<?php elseif ($why): ?>
    <div class="alert info"><?= e($why) ?></div>
<?php endif; ?>
<?php if (in_array($t['status'], \App\Services\IncidentService::OPEN_STATUSES, true)): ?>
    <a class="btn danger block" style="margin-top:.8rem" href="<?= e(url('/driver/trips/' . $t['booking_id'] . '/incident')) ?>">Report incident</a>
<?php endif; ?>
<?= \App\Core\View::partial('driver/trip_extra', ['t' => $t, 'now' => $now]) ?>
