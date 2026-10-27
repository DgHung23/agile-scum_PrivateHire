<div class="card">
    <h2>Test data</h2>
    <p>All demo passwords: <code>Password123</code>. Demo accounts are listed in the README.</p>
</div>

<div class="card">
    <h2>Flight tracking (simulated)</h2>
    <p class="hint">An airport pickup follows the real landing time (C6). Enter the time the flight actually lands.</p>
    <?php $flights = \App\Services\FlightService::upcoming(); ?>
    <?php if (!$flights): ?>
        <p class="muted">No upcoming airport pickups.</p>
    <?php endif; ?>
    <?php foreach ($flights as $f): ?>
        <form method="post" action="<?= e(url('/dev/landing')) ?>" class="row" style="margin-bottom:.5rem">
            <?= csrf_field() ?>
            <input type="hidden" name="booking_id" value="<?= (int) $f['booking_id'] ?>">
            <span><b><?= e($f['booking_ref']) ?></b> <?= e($f['flight_number']) ?> · pickup <?= e(dt($f['pickup_at'], 'D j M H:i')) ?><?= $f['meet_and_greet'] ? ' · meet &amp; greet' : '' ?></span>
            <input type="datetime-local" name="landed_at" value="<?= e(dt($f['actual_landing_at'] ?? $f['pickup_at'], 'Y-m-d\TH:i')) ?>" style="max-width:220px">
            <button class="btn small secondary">Set landing</button>
        </form>
    <?php endforeach; ?>
</div>
