<p><a href="<?= e(url('/admin/staff')) ?>">← Staff accounts</a></p>
<h1>Link driver profile</h1>
<form method="post" action="<?= e(url('/admin/staff/' . $account['staff_id'] . '/link')) ?>" class="card narrow" novalidate>
    <?= csrf_field() ?>
    <p>Account: <b><?= e($account['full_name']) ?></b> (<?= e($account['email']) ?>)</p>
    <?php if ($account['driver_id']): ?>
        <div class="alert warn">This account is already linked to a driver profile.</div>
    <?php elseif (!$drivers): ?>
        <div class="alert warn">Every driver profile already has an account. Control Centre adds new driver profiles (US-56).</div>
    <?php else: ?>
        <label for="driver_id">Driver profile</label>
        <select id="driver_id" name="driver_id">
            <option value="">Choose a driver profile</option>
            <?php foreach ($drivers as $d): ?>
                <option value="<?= (int) $d['driver_id'] ?>" <?= (string) old('driver_id') === (string) $d['driver_id'] ? 'selected' : '' ?>><?= e($d['full_name']) ?> – licence <?= e($d['licence_no']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= error_for('driver_id') ?>
        <p class="hint">One driver profile links to only one account.</p>
        <button class="btn accent">Link</button>
    <?php endif; ?>
</form>
