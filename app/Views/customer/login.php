<div class="narrow" style="margin:0 auto">
    <h1>Log in</h1>
    <?php if (\App\Core\Session::get('draft')): ?>
        <div class="alert info">Log in to book the journey you priced. Your journey details are kept.</div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/login')) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="login">Email or mobile number</label>
        <input type="text" id="login" name="login" value="<?= e(old('login')) ?>" autocomplete="username">
        <?= error_for('login') ?>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password">
        <div style="margin-top:1rem"><button class="btn accent block">Log in</button></div>
        <p class="muted" style="margin-top:.8rem">
            <a href="<?= e(url('/password/forgot')) ?>">Forgotten your password?</a> ·
            New customer? <a href="<?= e(url('/register')) ?>">Register</a>
        </p>
    </form>
</div>
