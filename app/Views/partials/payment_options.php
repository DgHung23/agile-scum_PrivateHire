<?php
/**
 * Payment choices for an online booking.
 * Variables: $payment (PaymentPolicy result), $total (pence), $cards (saved cards).
 */
use App\Services\CardPayment;

$cards = $cards ?? [];
$chosen = old('payment_option', $payment['options'][0] ?? '');
$chosenCard = (string) old('card_id', $cards ? (string) $cards[0]['card_id'] : '0');
?>
<?php if ($payment['message']): ?>
    <div class="alert warn"><?= e($payment['message']) ?></div>
<?php endif; ?>

<?php if (in_array('card', $payment['options'], true)): ?>
    <label class="check">
        <input type="radio" name="payment_option" value="card" <?= $chosen === 'card' ? 'checked' : '' ?>>
        <span><b>Pay now by card</b> – <?= money($total) ?>. Visa, Mastercard and American Express; your bank checks the card (VISA Check).</span>
    </label>
    <div class="note-box" style="margin:.4rem 0 .8rem 1.6rem">
        <?php foreach ($cards as $c): ?>
            <label class="check"><input type="radio" name="card_id" value="<?= (int) $c['card_id'] ?>" <?= $chosenCard === (string) $c['card_id'] ? 'checked' : '' ?>> <?= e(CardPayment::label($c)) ?></label>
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
        <label class="check"><input type="checkbox" name="save_card" value="1"> Save this card for next time (we keep only the card type, last 4 digits and expiry)</label>
    </div>
<?php endif; ?>

<?php if (in_array('pay_driver', $payment['options'], true)): ?>
    <label class="check">
        <input type="radio" name="payment_option" value="pay_driver" <?= $chosen === 'pay_driver' ? 'checked' : '' ?>>
        <span><b>Pay the driver</b> – cash or card in the car, <?= money($total) ?>. Your 15% online discount still applies.</span>
    </label>
<?php endif; ?>
