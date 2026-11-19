<?php
use App\Services\BalanceService;
?>
<div class="narrow" style="margin:0 auto">
    <h1>What you owe</h1>
    <?php if (!$balances): ?>
        <div class="alert success">You do not owe anything. You can <a href="<?= e(url('/quote')) ?>">book a ride</a>.</div>
    <?php else: ?>
        <div class="alert warn">You owe <b><?= money($owed) ?></b> from earlier trips. Until it is paid you cannot make a new booking or choose pay the driver (F9).</div>
        <div class="card">
            <table class="data">
                <thead><tr><th>Booking</th><th>Reason</th><th>Date</th><th>Amount</th></tr></thead>
                <tbody>
                <?php foreach ($balances as $d): ?>
                    <tr>
                        <td><a href="<?= e(url('/my/bookings/' . $d['booking_ref'])) ?>"><?= e($d['booking_ref']) ?></a></td>
                        <td><?= e(BalanceService::REASONS[$d['reason']] ?? $d['reason']) ?></td>
                        <td><?= e(dt($d['created_at'], 'j M Y')) ?></td>
                        <td><?= money(\App\Core\Money::toPence($d['amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><b>Total to pay: <?= money($owed) ?></b></p>
        </div>

        <form method="post" action="<?= e(url('/my/balance/pay')) ?>" class="card" novalidate>
            <?= csrf_field() ?>
            <h2>Pay in full</h2>
            <?= error_for('method') ?>
            <?php $method = old('method', 'card'); ?>
            <label class="check"><input type="radio" name="method" value="card" <?= $method === 'card' ? 'checked' : '' ?>> <span><b>Card</b> – Visa, Mastercard or American Express, checked by your bank</span></label>
            <div class="note-box" style="margin:.4rem 0 .8rem 1.6rem">
                <?php $chosenCard = (string) old('card_id', $cards ? (string) $cards[0]['card_id'] : '0'); ?>
                <?php foreach ($cards as $c): ?>
                    <label class="check"><input type="radio" name="card_id" value="<?= (int) $c['card_id'] ?>" <?= $chosenCard === (string) $c['card_id'] ? 'checked' : '' ?>> <?= e(\App\Services\CardPayment::label($c)) ?></label>
                <?php endforeach; ?>
                <?php if ($cards): ?>
                    <label class="check"><input type="radio" name="card_id" value="0" <?= $chosenCard === '0' ? 'checked' : '' ?>> A new card</label>
                <?php else: ?>
                    <input type="hidden" name="card_id" value="0">
                <?php endif; ?>
                <label for="card_number">Card number</label>
                <input type="text" id="card_number" name="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="4242 4242 4242 4242">
                <?= error_for('card_number') ?>
                <?= error_for('card_id') ?>
                <div class="grid grid-2">
                    <div><label for="card_expiry">Expiry (MM/YY)</label><input type="text" id="card_expiry" name="card_expiry" autocomplete="cc-exp" placeholder="08/29"></div>
                    <div><label for="card_cvv">Security code</label><input type="text" id="card_cvv" name="card_cvv" inputmode="numeric" autocomplete="cc-csc" maxlength="4"></div>
                </div>
                <label class="check"><input type="checkbox" name="save_card" value="1"> Save this card for next time</label>
            </div>
            <label class="check"><input type="radio" name="method" value="paypal" <?= $method === 'paypal' ? 'checked' : '' ?>> <span><b>PayPal</b> (simulated)</span></label>
            <div class="note-box" style="margin:.4rem 0 .8rem 1.6rem">
                <label for="paypal_email">PayPal e-mail address</label>
                <input type="email" id="paypal_email" name="paypal_email" value="<?= e((string) old('paypal_email', '')) ?>" placeholder="you@example.com">
                <?= error_for('paypal_email') ?>
            </div>
            <button class="btn accent block">Pay <?= money($owed) ?></button>
        </form>
    <?php endif; ?>
</div>
