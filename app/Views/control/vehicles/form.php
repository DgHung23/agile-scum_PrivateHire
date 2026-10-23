<?php $val = fn (string $k, $d = '') => old($k, $vehicle[$k] ?? $d); ?>
<h1><?= e($title) ?></h1>
<form method="post" action="<?= e(url($vehicle ? '/control/vehicles/' . $vehicle['vehicle_id'] : '/control/vehicles')) ?>" class="card narrow" novalidate>
    <?= csrf_field() ?>
    <label for="registration_no">Registration</label>
    <input type="text" id="registration_no" name="registration_no" value="<?= e($val('registration_no')) ?>" style="text-transform:uppercase">
    <?= error_for('registration_no') ?>
    <div class="grid grid-2">
        <div><label for="make">Make</label><input type="text" id="make" name="make" value="<?= e($val('make')) ?>"><?= error_for('make') ?></div>
        <div><label for="model">Model</label><input type="text" id="model" name="model" value="<?= e($val('model')) ?>"><?= error_for('model') ?></div>
    </div>
    <div class="grid grid-2">
        <div><label for="colour">Colour</label><input type="text" id="colour" name="colour" value="<?= e($val('colour')) ?>"><?= error_for('colour') ?></div>
        <div>
            <label for="type_code">Type</label>
            <select id="type_code" name="type_code">
                <?php foreach ($types as $code => $name): ?>
                    <option value="<?= e($code) ?>" <?= $val('type_code') === $code ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
            <?= error_for('type_code') ?>
        </div>
    </div>
    <label for="status">Status</label>
    <select id="status" name="status">
        <option value="active" <?= $val('status', 'active') === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="maintenance" <?= $val('status') === 'maintenance' ? 'selected' : '' ?>>Maintenance – cannot be assigned</option>
    </select>
    <?= error_for('status') ?>
    <label class="check"><input type="checkbox" name="is_reserve" value="1" <?= $val('is_reserve') ? 'checked' : '' ?>> Reserve cab (lent to a driver whose cab is in Maintenance)</label>
    <div style="margin-top:1rem" class="row">
        <button class="btn">Save</button>
        <a class="btn secondary" href="<?= e(url('/control/vehicles')) ?>">Cancel</a>
    </div>
</form>
