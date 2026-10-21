<div class="narrow" style="margin:0 auto">
    <h1><?= e($heading ?? 'Check your mobile') ?></h1>
    <p>Enter the 6-digit code we sent by SMS to <b><?= e($mobile) ?></b>. It expires in 5 minutes.</p>
    <form method="post" action="<?= e(url($action)) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="code">Code</label>
        <input type="text" id="code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" style="max-width:180px;font-size:1.3rem;letter-spacing:.3em">
        <?= error_for('code') ?>
        <div style="margin-top:1rem"><button class="btn accent">Confirm</button></div>
    </form>
    <form method="post" action="<?= e(url($resend)) ?>">
        <?= csrf_field() ?>
        <button class="link-btn">Send me a new code</button>
    </form>
</div>
