<div class="narrow" style="margin:0 auto">
    <h1>Choose a new password</h1>
    <form method="post" action="<?= e(url($action)) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <?php if ($otp): ?>
            <label for="code">Code sent by SMS to <?= e($mobile) ?></label>
            <input type="text" id="code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" style="max-width:180px">
            <?= error_for('code') ?>
        <?php endif; ?>
        <label for="password">New password <span class="hint">– at least 8 characters</span></label>
        <input type="password" id="password" name="password" autocomplete="new-password">
        <?= error_for('password') ?>
        <label for="password_confirm">Repeat the new password</label>
        <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password">
        <?= error_for('password_confirm') ?>
        <div style="margin-top:1rem"><button class="btn accent">Change password</button></div>
    </form>
</div>
