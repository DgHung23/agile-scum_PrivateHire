<div class="spread">
    <h1>Staff accounts</h1>
    <a class="btn" href="<?= e(url('/admin/staff/new')) ?>">Create account</a>
</div>
<table class="data">
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Driver profile</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($accounts as $a): ?>
        <tr>
            <td><b><?= e($a['full_name']) ?></b></td>
            <td><?= e($a['email']) ?></td>
            <td><?= e(\App\Controllers\StaffAuthController::ROLE_NAMES[$a['role']] ?? $a['role']) ?></td>
            <td>
                <?php if ($a['role'] !== 'driver'): ?>–
                <?php elseif ($a['driver_id']): ?><?= e($a['driver_name']) ?> <span class="muted"><?= e($a['licence_no']) ?></span>
                <?php else: ?><span class="badge warn">Not linked</span><?php endif; ?>
            </td>
            <td><?= $a['is_locked'] ? '<span class="badge err">Locked</span>' : '<span class="badge ok">Active</span>' ?></td>
            <td><?= $a['role'] === 'driver' && !$a['driver_id'] ? '<a href="' . e(url('/admin/staff/' . $a['staff_id'] . '/link')) . '">Link driver profile</a>' : '' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<p class="hint">The Admin creates accounts and links drivers only. Admin has no booking, dispatch or customer screens (Table 2.2).</p>
