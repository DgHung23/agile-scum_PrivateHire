<h1><?= e($title) ?></h1>
<form method="post" action="<?= e(url('/admin/staff')) ?>" class="card narrow" novalidate>
    <?= csrf_field() ?>
    <label for="full_name">Name</label>
    <input type="text" id="full_name" name="full_name" value="<?= e((string) old('full_name', '')) ?>">
    <?= error_for('full_name') ?>
    <label for="email">Email (used to log in)</label>
    <input type="email" id="email" name="email" value="<?= e((string) old('email', '')) ?>" autocomplete="off">
    <?= error_for('email') ?>
    <label for="role">Role</label>
    <select id="role" name="role">
        <option value="">Choose a role</option>
        <?php foreach ($roles as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= old('role') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <?= error_for('role') ?>
    <label for="password">First password (at least 8 characters)</label>
    <input type="password" id="password" name="password" autocomplete="new-password">
    <?= error_for('password') ?>
    <p class="hint">A Driver account cannot log in until you link it to a driver profile.</p>
    <button class="btn accent">Create account</button>
    <a class="btn secondary" href="<?= e(url('/admin/staff')) ?>">Cancel</a>
</form>
