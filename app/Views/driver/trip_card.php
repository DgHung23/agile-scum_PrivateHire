<?php
use App\Models\Booking;
use App\Services\FlightService;
/** One trip in the driver's list. Variable: $t */
$note = FlightService::driverNote($t);
?>
<a class="trip-card" href="<?= e(url('/driver/trips/' . $t['booking_id'])) ?>" style="display:block;color:inherit;text-decoration:none">
    <div class="spread">
        <b><?= e(dt($t['pickup_at'], 'D j M, H:i')) ?></b>
        <span class="badge <?= in_array($t['status'], ['completed'], true) ? 'ok' : ($t['status'] === 'no_show' ? 'err' : 'info') ?>"><?= e(Booking::STATUS_LABELS[$t['status']]) ?></span>
    </div>
    <div><?= e($t['pickup_address']) ?></div>
    <div class="muted">→ <?= !empty($t['via_address']) ? e($t['via_address']) . ' → ' : '' ?><?= e($t['service_type'] === 'daily_hire' ? $t['planned_itinerary'] : $t['dropoff_address']) ?></div>
    <div class="hint"><?= e(Booking::serviceLabel($t)) ?> · <?= (int) $t['passengers'] ?> passenger(s) · <?= e($t['booking_ref']) ?></div>
    <?php if ($note): ?><div class="note-box" style="margin-top:.4rem"><?= e($note) ?></div><?php endif; ?>
</a>
