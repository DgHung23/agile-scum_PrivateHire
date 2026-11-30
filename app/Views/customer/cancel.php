<?php use App\Core\Money; ?>
<p><a href="<?= e(url('/my/bookings/' . $b['booking_ref'])) ?>">← Booking <?= e($b['booking_ref']) ?></a></p>
<h1>Cancel booking <?= e($b['booking_ref']) ?></h1>
<p><?= e(dt($b['pickup_at'])) ?> · <?= e($b['pickup_address']) ?> · <?= money(Money::toPence($b['total_amount'])) ?> (<?= $b['payment_option'] === 'pay_driver' ? 'pay the driver' : 'paid by card' ?>)</p>
<div class="grid grid-2">
    <div>
        <?php if ($legs): ?>
            <div class="card">
                <h2>Choose the day to cancel</h2>
                <p class="hint">Each day is charged under the time band of its own start (I13).</p>
                <?php foreach ($legs as $l): $leg = $l['leg']; $t = $l['terms']; ?>
                    <div class="spread" style="border-top:1px solid var(--hairline);padding:12px 0">
                        <div>
                            <b>Day <?= (int) $leg['day_number'] ?></b> – <?= e(dt($leg['leg_date'] . ' ' . substr($b['pickup_at'], 11), 'D j M H:i')) ?><br>
                            <span class="hint"><?= e($leg['status'] === 'cancelled' ? 'Cancelled' : $t['message']) ?></span>
                        </div>
                        <?php if ($t['allowed']): ?>
                            <form method="post" action="<?= e(url('/my/bookings/' . $b['booking_ref'] . '/cancel')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="leg_id" value="<?= (int) $leg['leg_id'] ?>">
                                <button class="btn small <?= $t['fee'] > 0 || $t['late'] ? 'danger' : 'secondary' ?>">Cancel day <?= (int) $leg['day_number'] ?><?= $t['fee'] > 0 ? ' – ' . money($t['fee']) . ' fee' : '' ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php elseif ($terms['allowed']): ?>
            <div class="card">
                <h2>Cost if you cancel now</h2>
                <div class="alert <?= $terms['fee'] > 0 || $terms['late'] ? 'warn' : 'success' ?>">
                    <?= e($terms['message']) ?>
                    <?php if ($terms['fee'] > 0): ?>
                        <?= $b['payment_option'] === 'pay_driver' ? 'The fee is recorded as a balance to pay before your next pay-the-driver booking.' : 'The fee is taken from your refund.' ?>
                    <?php endif; ?>
                </div>
                <?php if ($terms['late']): ?>
                    <p class="hint"><?= \App\Services\PaymentPolicy::STRIKE_LIMIT ?> late cancellations or No-shows in <?= \App\Services\PaymentPolicy::STRIKE_MONTHS ?> months mean new bookings must be paid in advance (I9).</p>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/my/bookings/' . $b['booking_ref'] . '/cancel')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn danger">Cancel this booking</button>
                    <a class="btn secondary" href="<?= e(url('/my/bookings/' . $b['booking_ref'])) ?>">Keep booking</a>
                </form>
            </div>
        <?php else: ?>
            <div class="alert warn"><?= e($terms['message']) ?></div>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>Cancellation charges</h2>
        <?= \App\Core\View::partial('partials/cancel_bands', ['current' => $terms['band'], 'asap' => $b['booking_type'] === 'asap']) ?>
        <p class="hint">Refunds go back to the card used to pay (F6).</p>
    </div>
</div>
