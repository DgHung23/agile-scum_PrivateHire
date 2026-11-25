<?php
/** What changes and how the price difference is settled. Variables: $b, $p (preview), $action, $staff. */
use App\Core\Money;

$diff = $p['difference'];
$paidWith = $b['payment_option'] === 'pay_driver' ? 'pay the driver' : 'card';
?>
<div class="grid grid-2">
    <div class="card">
        <h2>What changes</h2>
        <?php if ($p['changes']): ?>
            <ul><?php foreach ($p['changes'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul>
        <?php else: ?>
            <p class="muted">Only the price changes.</p>
        <?php endif; ?>
        <p class="hint">Reference <b><?= e($b['booking_ref']) ?></b> stays the same.</p>
    </div>
    <div class="card">
        <h2>Price</h2>
        <table class="price-table">
            <tr><td>Price now</td><td><?= money($p['old_total']) ?></td></tr>
            <tr><td>New price</td><td><?= money($p['new_total']) ?></td></tr>
            <tr class="total"><td><?= $diff > 0 ? 'Extra to pay' : ($diff < 0 ? 'Refund' : 'Difference') ?></td><td><?= money(abs($diff)) ?></td></tr>
        </table>
        <p class="hint">
            <?php if ($diff === 0): ?>The price does not change.
            <?php elseif ($b['payment_option'] === 'pay_driver'): ?>You pay the driver, so the amount due is updated.
            <?php elseif ($diff > 0 && $p['terms']['stage'] === 'on_the_way'): ?>The driver is on the way, so the driver collects the extra amount.
            <?php elseif ($diff > 0): ?>The extra amount is charged to the card you paid with. If it fails, nothing is changed.
            <?php else: ?>The difference is refunded to the card you paid with.
            <?php endif; ?>
        </p>
    </div>
</div>
<form method="post" action="<?= e(url($action)) ?>" class="card" novalidate>
    <?= csrf_field() ?>
    <?php if ($staff): ?>
        <label for="reason">Reason for the change (required)</label>
        <input type="text" id="reason" name="reason" maxlength="255" value="<?= e((string) old('reason', '')) ?>">
        <?= error_for('reason') ?>
    <?php endif; ?>
    <button class="btn accent">Confirm the change</button>
</form>
