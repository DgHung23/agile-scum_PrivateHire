<?php
/** Payment choices for an online booking. Variables: $payment (PaymentPolicy result), $total (pence). */
$chosen = old('payment_option', $payment['options'][0] ?? '');
?>
<?php if ($payment['message']): ?>
    <div class="alert warn"><?= e($payment['message']) ?></div>
<?php endif; ?>
<?php if (in_array('pay_driver', $payment['options'], true)): ?>
    <label class="check">
        <input type="radio" name="payment_option" value="pay_driver" <?= $chosen === 'pay_driver' ? 'checked' : '' ?>>
        <span><b>Pay the driver</b> – cash or card in the car, <?= money($total) ?>. Your 15% online discount still applies.</span>
    </label>
<?php endif; ?>
