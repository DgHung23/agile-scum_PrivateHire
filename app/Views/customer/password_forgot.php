<div class="narrow" style="margin:0 auto">
    <h1>Reset your password</h1>
    <p class="muted">Enter the email or mobile number of your account. We will email you a link, or text you a code if your account has no email.</p>
    <form method="post" action="<?= e(url('/password/forgot')) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="login">Email or mobile number</label>
        <input type="text" id="login" name="login" value="<?= e(old('login')) ?>">
        <?= error_for('login') ?>
        <div style="margin-top:1rem"><button class="btn accent">Send</button></div>
    </form>
</div>
