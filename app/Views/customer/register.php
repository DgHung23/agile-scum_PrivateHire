<div class="narrow" style="margin:0 auto">
    <h1>Create your account</h1>
    <p class="muted">You need an account to book online. No card is needed now.</p>
    <form method="post" action="<?= e(url('/register')) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" value="<?= e(old('full_name')) ?>" autocomplete="name">
        <?= error_for('full_name') ?>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email">
        <?= error_for('email') ?>

        <label for="mobile">Mobile number <span class="hint">– we will text you a code to check it</span></label>
        <input type="tel" id="mobile" name="mobile" value="<?= e(old('mobile')) ?>" placeholder="07700 900123" autocomplete="tel">
        <?= error_for('mobile') ?>

        <div class="grid grid-2">
            <div>
                <label for="address_line">Address</label>
                <input type="text" id="address_line" name="address_line" value="<?= e(old('address_line')) ?>" autocomplete="street-address">
                <?= error_for('address_line') ?>
            </div>
            <div>
                <label for="postcode">Postcode</label>
                <input type="text" id="postcode" name="postcode" value="<?= e(old('postcode')) ?>" autocomplete="postal-code">
                <?= error_for('postcode') ?>
            </div>
        </div>

        <label for="password">Password <span class="hint">– at least 8 characters</span></label>
        <input type="password" id="password" name="password" autocomplete="new-password">
        <?= error_for('password') ?>

        <label class="check" style="margin-top:1rem">
            <input type="checkbox" name="marketing_opt_in" value="1" <?= old('marketing_opt_in') ? 'checked' : '' ?>>
            <span>Send me offers by email or SMS <span class="hint">(optional, you can change this later)</span></span>
        </label>

        <div style="margin-top:1rem"><button class="btn accent">Continue</button></div>
        <p class="muted" style="margin-top:.8rem">Already registered? <a href="<?= e(url('/login')) ?>">Log in</a></p>
    </form>
</div>
