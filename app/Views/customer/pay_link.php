<?php use App\Core\Money; ?>
<div class="narrow" style="margin:0 auto">
    <h1><?= $link['purpose'] === 'balance' ? 'Pay what you owe' : 'Pay for your ride' ?></h1>
    <?php if ($link['status'] === 'paid'): ?>
        <div class="alert success"><b>Payment received.</b><?= $link['purpose'] === 'balance' ? ' Your balance is paid, a receipt was sent and you can book again.' : ($paid ? ' Your booking reference is <b>' . e($paid) . '</b>.' : '') . ' We have sent the confirmation by SMS.' ?></div>
    <?php elseif ($link['status'] !== 'sent'): ?>
        <div class="alert warn">This payment link has expired or is no longer valid. Nothing was charged. Please call us and we will send a new link.</div>
    <?php else: ?>
        <div class="card">
            <?php if ($link['purpose'] === 'balance'): ?>
                <table class="data"><thead><tr><th>Booking</th><th>Reason</th><th>Amount</th></tr></thead><tbody>
                <?php foreach ($balances as $d): ?>
                    <tr><td><?= e($d['booking_ref']) ?></td><td><?= e(\App\Services\BalanceService::REASONS[$d['reason']] ?? $d['reason']) ?></td><td><?= money(Money::toPence($d['amount'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
            <?php else: ?>
                <?= \App\Core\View::partial('partials/quote_summary', ['draft' => $draft]) ?>
            <?php endif; ?>
        </div>
        <form method="post" action="<?= e(url('/pay/' . $token)) ?>" class="card" novalidate>
            <?= csrf_field() ?>
            <p>Amount: <b><?= money(Money::toPence($link['amount'])) ?></b> · link valid until <?= e(dt($link['expires_at'], 'H:i')) ?></p>
            <label for="card_number">Card number</label>
            <input type="text" id="card_number" name="card_number" inputmode="numeric" autocomplete="cc-number">
            <?= error_for('card_number') ?>
            <div class="grid grid-2">
                <div><label for="card_expiry">Expiry (MM/YY)</label><input type="text" id="card_expiry" name="card_expiry" autocomplete="cc-exp"></div>
                <div><label for="card_cvv">Security code</label><input type="text" id="card_cvv" name="card_cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc"></div>
            </div>
            <p class="hint">Visa, Mastercard or American Express, checked by your bank. Nobody at PrivateHire Cars sees your card number.</p>
            <button class="btn accent block">Pay <?= money(Money::toPence($link['amount'])) ?></button>
        </form>
    <?php endif; ?>
</div>
