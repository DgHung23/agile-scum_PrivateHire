<div class="steps"><span>1 Journey</span><span>2 Quote</span><span class="on">3 Book</span><span>4 Confirmed</span></div>
<h1>Book your ride</h1>
<form method="post" action="<?= e(url('/book')) ?>" class="grid grid-2" novalidate>
    <?= csrf_field() ?>
    <div class="card">
        <h2>Your journey</h2>
        <?= \App\Core\View::partial('partials/quote_summary', ['draft' => $draft]) ?>
        <p class="muted" style="margin-top:.6rem">This is the price you pay. It does not change for traffic or busy times (E7).
            <a href="<?= e(url('/quote')) ?>">Change journey</a></p>
    </div>
    <div>
        <div class="card">
            <h2>Booking updates</h2>
            <?php $notify = old('notify_channel', $customer['email'] ? 'email' : 'sms'); ?>
            <label class="check"><input type="radio" name="notify_channel" value="email" <?= $notify === 'email' ? 'checked' : '' ?> <?= $customer['email'] ? '' : 'disabled' ?>> By email<?= $customer['email'] ? ' to ' . e($customer['email']) : ' (no email on your account)' ?></label>
            <label class="check"><input type="radio" name="notify_channel" value="sms" <?= $notify === 'sms' ? 'checked' : '' ?>> By SMS to <?= e($customer['mobile']) ?></label>
            <p class="hint">The "driver is arriving" alert is always sent by SMS.</p>
        </div>

        <div class="card">
            <h2>Payment</h2>
            <?= \App\Core\View::partial('partials/payment_options', ['payment' => $payment, 'total' => $draft['quote']['total'], 'cards' => $cards]) ?>
            <?= error_for('payment_option') ?>
        </div>

        <div class="card">
            <h2>If you need to cancel</h2>
            <?= \App\Core\View::partial('partials/cancel_bands', ['asap' => ($draft['when'] ?? '') === 'asap']) ?>
            <p class="hint"><b>Late cancellations count:</b> <?= \App\Services\PaymentPolicy::STRIKE_LIMIT ?> late cancellations or No-shows in <?= \App\Services\PaymentPolicy::STRIKE_MONTHS ?> months mean new bookings must be paid in advance.</p>
        </div>

        <button class="btn accent block" <?= $payment['options'] ? '' : 'disabled' ?>>Confirm booking – <?= money($draft['quote']['total']) ?></button>
    </div>
</form>
