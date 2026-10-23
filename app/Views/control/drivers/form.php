<?php
use App\Services\ShiftCalendar;
$val = fn (string $k, $d = '') => old($k, $driver[$k] ?? $d);
?>
<h1><?= e($title) ?></h1>
<form method="post" action="<?= e(url($driver ? '/control/drivers/' . $driver['driver_id'] : '/control/drivers')) ?>" class="card narrow" novalidate>
    <?= csrf_field() ?>
    <label for="full_name">Name</label>
    <input type="text" id="full_name" name="full_name" value="<?= e($val('full_name')) ?>">
    <?= error_for('full_name') ?>
    <div class="grid grid-2">
        <div><label for="licence_no">Licence number</label><input type="text" id="licence_no" name="licence_no" value="<?= e($val('licence_no')) ?>" style="text-transform:uppercase"><?= error_for('licence_no') ?></div>
        <div><label for="phone">Phone</label><input type="tel" id="phone" name="phone" value="<?= e($val('phone')) ?>"><?= error_for('phone') ?></div>
    </div>
    <label for="status">Status</label>
    <select id="status" name="status">
        <option value="working" <?= $val('status', 'working') === 'working' ? 'selected' : '' ?>>Working</option>
        <option value="stopped" <?= $val('status') === 'stopped' ? 'selected' : '' ?>>Stopped – cannot be assigned</option>
    </select>
    <?= error_for('status') ?>
    <div class="grid grid-2">
        <div>
            <label for="fixed_shift">Fixed shift</label>
            <select id="fixed_shift" name="fixed_shift">
                <?php foreach (ShiftCalendar::SHIFTS as $k => $s): ?>
                    <option value="<?= e($k) ?>" <?= $val('fixed_shift') === $k ? 'selected' : '' ?>><?= e($s[2]) ?></option>
                <?php endforeach; ?>
            </select>
            <?= error_for('fixed_shift') ?>
        </div>
        <div>
            <label for="weekly_day_off">Weekly day off</label>
            <select id="weekly_day_off" name="weekly_day_off">
                <?php foreach (ShiftCalendar::DAYS as $n => $day): ?>
                    <option value="<?= $n ?>" <?= (int) $val('weekly_day_off', 7) === $n ? 'selected' : '' ?>><?= e($day) ?></option>
                <?php endforeach; ?>
            </select>
            <?= error_for('weekly_day_off') ?>
        </div>
    </div>
    <label for="fixed_vehicle_id">Fixed cab <span class="hint">– one cab is shared by at most three drivers on different shifts</span></label>
    <select id="fixed_vehicle_id" name="fixed_vehicle_id">
        <option value="">No cab yet</option>
        <?php foreach ($vehicles as $v): ?>
            <option value="<?= (int) $v['vehicle_id'] ?>" <?= (string) $val('fixed_vehicle_id') === (string) $v['vehicle_id'] ? 'selected' : '' ?>>
                <?= e($v['registration_no'] . ' – ' . $v['type_name'] . ', ' . $v['make'] . ' ' . $v['model'] . ($v['status'] === 'maintenance' ? ' (Maintenance)' : '')) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?= error_for('fixed_vehicle_id') ?>
    <label class="check"><input type="checkbox" name="has_opt_out" value="1" <?= $val('has_opt_out') ? 'checked' : '' ?>> Signed the opt-out (may finish a trip up to 5 hours after the shift)</label>
    <div style="margin-top:1rem" class="row">
        <button class="btn">Save</button>
        <a class="btn secondary" href="<?= e(url('/control/drivers')) ?>">Cancel</a>
    </div>
</form>
