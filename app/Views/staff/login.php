<div class="narrow">
    <h1>Staff log in</h1>
    <p class="muted">Call Centre, Control Centre, drivers, Manager and Admin use this one app. You will see only the screens of your role.</p>
    <form method="post" action="<?= e(url('/staff/login')) ?>" class="card" novalidate>
        <?= csrf_field() ?>
        <label for="email">Work email</label>
        <input type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="username">
        <?= error_for('email') ?>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password">
        <div style="margin-top:1rem"><button class="btn block">Log in</button></div>
    </form>
</div>
