<?php /** Payment options for a phone or walk-in booking. Variables: $payment, $customer. */ ?>
<?php if (in_array('pay_driver', $payment['options'], true)): ?>
    <label class="check"><input type="radio" name="payment_option" value="pay_driver" checked> <span><b>Pay the driver</b> – cash or card in the car</span></label>
<?php endif; ?>
