<p><a href="<?= e(url('/callcentre/book')) ?>">← Change journey</a></p>
<h1>Confirm with <?= e($customer['full_name']) ?></h1>
<div class="grid grid-2">
    <div class="card">
        <?= \App\Core\View::partial('partials/quote_summary', ['draft' => $draft]) ?>
        <p class="hint" style="margin-top:.6rem">Read the price to the caller. No online discount for phone and walk-in bookings (B6).</p>
    </div>
    <div>
        <?php if ($check['availability']['available']): ?>
            <div class="alert success"><?= (int) $check['availability']['free_pairs'] ?> driver and cab pair(s) free for this trip (B8).</div>
            <form method="post" action="<?= e(url('/callcentre/book/confirm')) ?>" class="card">
                <?= csrf_field() ?>
                <h2>Payment</h2>
                <?php if ($payment['message']): ?><div class="alert warn"><?= e($payment['message']) ?></div><?php endif; ?>
                <?= \App\Core\View::partial('callcentre/payment_choice', ['payment' => $payment, 'customer' => $customer]) ?>
                <?= error_for('payment_option') ?>
                <p class="hint">Messages for this booking go by SMS to <?= e($customer['mobile']) ?> (B3).</p>
                <button class="btn" <?= $payment['options'] ? '' : 'disabled' ?>>Confirm booking</button>
            </form>
        <?php else: ?>
            <div class="alert warn"><b>No cab is free for this trip.</b> <?= e($check['availability']['reason']) ?></div>
            <?php $alt = $check['alternatives']; ?>
            <?php if ($alt && ($alt['times'] || $alt['types'])): ?>
                <div class="card">
                    <h3>Offer instead</h3>
                    <ul>
                        <?php foreach ($alt['times'] as $t): ?><li>Same cab at <b><?= e($t->format('H:i')) ?></b> on <?= e($t->format('D j M')) ?></li><?php endforeach; ?>
                        <?php foreach ($alt['types'] as $t): ?><li>A <b><?= e($t['name']) ?></b> at the same time</li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
