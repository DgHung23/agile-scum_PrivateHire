<h1>Check the mobile number</h1>
<p>Ask <b><?= e($p['full_name']) ?></b> to read out the 6-digit code sent to <b><?= e($p['mobile']) ?></b> (B4).</p>
<form method="post" action="<?= e(url('/callcentre/customers/new/verify')) ?>" class="card narrow" novalidate>
    <?= csrf_field() ?>
    <label for="code">Code</label>
    <input type="text" id="code" name="code" inputmode="numeric" maxlength="6" style="max-width:160px">
    <?= error_for('code') ?>
    <div style="margin-top:.8rem"><button class="btn">Create profile</button></div>
</form>
<form method="post" action="<?= e(url('/callcentre/customers/new/resend')) ?>">
    <?= csrf_field() ?><button class="link-btn">Send a new code</button>
</form>
