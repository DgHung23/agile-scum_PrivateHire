<?php /** Payment options for a phone or walk-in booking. Variables: $payment, $customer. Staff never take card details (F3). */ ?>
<?php $hasLink = in_array('link', $payment['options'], true); ?>
<?php if ($hasLink): ?>
    <label class="check"><input type="radio" name="payment_option" value="link" checked> <span><b>Send a payment link</b> – by SMS to <?= e($customer['mobile']) ?>, paid by card on the customer's own phone, valid 30 minutes</span></label>
<?php endif; ?>
<?php if (in_array('pay_driver', $payment['options'], true)): ?>
    <label class="check"><input type="radio" name="payment_option" value="pay_driver" <?= $hasLink ? '' : 'checked' ?>> <span><b>Pay the driver</b> – cash or card in the car</span></label>
<?php endif; ?>
