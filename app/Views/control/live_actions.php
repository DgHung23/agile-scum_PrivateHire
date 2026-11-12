<?php
/** US-31: No-show actions on the live trips page. Variables: $r (trip), $now. */
use App\Services\NoShowService;

$from = NoShowService::availableFrom($r);
if ($from === null) {
    return;
}
?>
<?php if ($now < $from): ?>
    <span class="hint">No-show possible from <?= e($from->format('H:i')) ?></span>
<?php else: ?>
    <div class="note-box">
        <b>Passenger not on board.</b> Call <?= e($r['customer_mobile']) ?>.
        <form method="post" action="<?= e(url('/control/bookings/' . $r['booking_id'] . '/no-show')) ?>" style="margin-top:.4rem">
            <?= csrf_field() ?>
            <select name="reason" style="max-width:220px">
                <option>Customer could not be reached</option>
                <option>Customer said they are not coming</option>
                <option>Customer still did not appear after the extra wait</option>
            </select>
            <button class="btn small danger">Record No-show</button>
        </form>
        <?php if ($r['service_type'] !== 'daily_hire' && !$r['extra_wait_extended']): ?>
            <form method="post" action="<?= e(url('/control/bookings/' . $r['booking_id'] . '/extend-wait')) ?>" style="margin-top:.3rem">
                <?= csrf_field() ?>
                <button class="btn small secondary">On the way – wait 30 more minutes</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
