<div class="spread">
    <h1>Vehicles</h1>
    <a class="btn" href="<?= e(url('/control/vehicles/new')) ?>">Add vehicle</a>
</div>
<table class="data">
    <thead><tr><th>Registration</th><th>Make and model</th><th>Colour</th><th>Type</th><th>Status</th><th>Drivers (fixed)</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($vehicles as $v): ?>
        <tr>
            <td><b><?= e($v['registration_no']) ?></b><?= $v['is_reserve'] ? ' <span class="badge info">Reserve</span>' : '' ?></td>
            <td><?= e($v['make'] . ' ' . $v['model']) ?></td>
            <td><?= e($v['colour']) ?></td>
            <td><?= e($v['type_name']) ?></td>
            <td><span class="badge <?= $v['status'] === 'active' ? 'ok' : 'warn' ?>"><?= $v['status'] === 'active' ? 'Active' : 'Maintenance' ?></span></td>
            <td><?= e($v['drivers'] ?? '–') ?></td>
            <td><a href="<?= e(url('/control/vehicles/' . $v['vehicle_id'] . '/edit')) ?>">Edit</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
