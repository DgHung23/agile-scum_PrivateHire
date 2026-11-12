<p><a href="<?= e(url('/callcentre')) ?>">← Identify caller</a></p>
<h1>Create customer profile</h1>
<form method="post" action="<?= e(url('/callcentre/customers')) ?>" class="card narrow" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="channel" value="<?= e(old('channel', $channel)) ?>">
    <label for="full_name">Full name</label>
    <input type="text" id="full_name" name="full_name" value="<?= e(old('full_name')) ?>">
    <?= error_for('full_name') ?>
    <label for="mobile">Mobile number <span class="hint">– a code is sent to it and the caller reads it back</span></label>
    <input type="tel" id="mobile" name="mobile" value="<?= e(old('mobile', $mobile)) ?>">
    <?= error_for('mobile') ?>
    <div class="grid grid-2">
        <div><label for="address_line">Address</label><input type="text" id="address_line" name="address_line" value="<?= e(old('address_line')) ?>"><?= error_for('address_line') ?></div>
        <div><label for="postcode">Postcode</label><input type="text" id="postcode" name="postcode" value="<?= e(old('postcode')) ?>"><?= error_for('postcode') ?></div>
    </div>
    <label for="email">Email <span class="hint">(optional)</span></label>
    <input type="email" id="email" name="email" value="<?= e(old('email')) ?>">
    <?= error_for('email') ?>
    <div style="margin-top:1rem"><button class="btn">Send code</button></div>
</form>
