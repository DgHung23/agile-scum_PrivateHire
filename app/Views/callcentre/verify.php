<p><a href="<?= e(url('/callcentre')) ?>">← Identify caller</a></p>
<h1>Verify caller</h1>
<p class="hint">Mobile <?= e($customer['mobile']) ?>. Ask the caller – do not read the answers out. 2 of 3 correct opens the profile; a customer with no trips must give both name and address (B2).</p>
<div class="grid grid-2">
    <form method="post" action="<?= e(url('/callcentre/customers/' . $customer['customer_id'] . '/verify')) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="channel" value="<?= e($channel) ?>">
        <label for="full_name">1. Full name</label>
        <input type="text" id="full_name" name="full_name" autocomplete="off">
        <label for="address">2. Address or postcode</label>
        <input type="text" id="address" name="address" autocomplete="off">
        <label for="last_trip">3. Date of last trip</label>
        <input type="date" id="last_trip" name="last_trip">
        <div style="margin-top:.8rem"><button class="btn">Check answers</button></div>
    </form>
    <div class="card">
        <h2>Verify by SMS code</h2>
        <p>If the caller cannot answer, send a code to the registered mobile and ask them to read it out (N2).</p>
        <form method="post" action="<?= e(url('/callcentre/customers/' . $customer['customer_id'] . '/otp')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="channel" value="<?= e($channel) ?>">
            <button class="btn secondary"><?= $otpSent ? 'Send a new code' : 'Send code' ?></button>
        </form>
        <?php if ($otpSent): ?>
            <form method="post" action="<?= e(url('/callcentre/customers/' . $customer['customer_id'] . '/otp/check')) ?>" style="margin-top:.8rem" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="channel" value="<?= e($channel) ?>">
                <label for="code">Code read out by the caller</label>
                <input type="text" id="code" name="code" inputmode="numeric" maxlength="6" style="max-width:160px">
                <?= error_for('code') ?>
                <div style="margin-top:.6rem"><button class="btn">Check code</button></div>
            </form>
        <?php endif; ?>
    </div>
</div>
