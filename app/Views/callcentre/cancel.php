<?php use App\Core\Money; ?>
<p><a href="<?= e(url('/callcentre/bookings/' . $b['booking_ref'])) ?>">← Booking <?= e($b['booking_ref']) ?></a></p>
<h1>Cancel <?= e($b['booking_ref']) ?> for the caller</h1>
<p><?= e(dt($b['pickup_at'])) ?> · <?= e($b['pickup_address']) ?> · <?= money(Money::toPence($b['total_amount'])) ?> (<?= $b['payment_option'] === 'pay_driver' ? 'pay the driver' : 'prepaid' ?>)</p>
<div class="grid grid-2">
    <div>
        <?php if (!$terms['allowed'] && !$legs): ?>
            <div class="alert warn"><?= e($terms['message']) ?></div>
        <?php else: ?>
            <form method="post" action="<?= e(url('/callcentre/bookings/' . $b['booking_ref'] . '/cancel')) ?>" class="card" novalidate>
                <?= csrf_field() ?>
                <h2>Read the cost to the caller</h2>
                <?php if ($legs): ?>
                    <p class="hint">A Daily hire in London is cancelled day by day (I13).</p>
                    <?php $first = true; foreach ($legs as $l): $leg = $l['leg']; $t = $l['terms']; ?>
                        <label class="check">
                            <input type="radio" name="leg_id" value="<?= (int) $leg['leg_id'] ?>" <?= $t['allowed'] ? '' : 'disabled' ?> <?= $t['allowed'] && $first ? 'checked' : '' ?>>
                            <span><b>Day <?= (int) $leg['day_number'] ?></b> (<?= e(dt($leg['leg_date'], 'D j M')) ?>): <?= e($leg['status'] === 'cancelled' ? 'already cancelled' : $t['message']) ?></span>
                        </label>
                    <?php if ($t['allowed']) { $first = false; } endforeach; ?>
                <?php else: ?>
                    <div class="alert <?= $terms['fee'] > 0 || $terms['late'] ? 'warn' : 'success' ?>">
                        <?= e($terms['message']) ?>
                        <?php if ($terms['fee'] > 0): ?>
                            <?= $b['payment_option'] === 'pay_driver' ? 'The fee becomes an outstanding balance.' : 'The fee is taken from the refund.' ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <p class="hint">Fees cannot be waived and no goodwill refund can be given.</p>
                <label for="reason">Reason</label>
                <select id="reason" name="reason">
                    <option value="">Choose…</option>
                    <?php foreach ($reasons as $r): ?><option <?= old('reason') === $r ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?>
                </select>
                <?= error_for('reason') ?>
                <label for="detail">Details <span class="hint">(required for Other)</span></label>
                <input type="text" id="detail" name="detail" value="<?= e(old('detail')) ?>" maxlength="200">
                <div style="margin-top:.8rem"><button class="btn danger">Cancel booking</button></div>
            </form>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>Cancellation charges</h2>
        <?= \App\Core\View::partial('partials/cancel_bands', ['current' => $terms['band'], 'asap' => $b['booking_type'] === 'asap']) ?>
    </div>
</div>
