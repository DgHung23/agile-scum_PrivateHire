<?php use App\Services\ShiftCalendar; ?>
<div class="spread">
    <h1>Drivers</h1>
    <a class="btn" href="<?= e(url('/control/drivers/new')) ?>">Add driver</a>
</div>
<table class="data">
    <thead><tr><th>Name</th><th>Licence</th><th>Phone</th><th>Status</th><th>Fixed shift</th><th>Day off</th><th>Fixed cab</th><th>Opt-out</th><th>Now</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($drivers as $d): ?>
        <tr>
            <td><b><?= e($d['full_name']) ?></b></td>
            <td><?= e($d['licence_no']) ?></td>
            <td><?= e($d['phone']) ?></td>
            <td><span class="badge <?= $d['status'] === 'working' ? 'ok' : 'err' ?>"><?= $d['status'] === 'working' ? 'Working' : 'Stopped' ?></span></td>
            <td><?= e(ShiftCalendar::label($d['fixed_shift'])) ?></td>
            <td><?= e(ShiftCalendar::DAYS[(int) $d['weekly_day_off']] ?? '') ?></td>
            <td><?= e($d['registration_no'] ?? '–') ?> <?= $d['type_code'] ? '<span class="muted">' . e($d['type_code']) . '</span>' : '' ?>
                <?= ($d['vehicle_status'] ?? '') === 'maintenance' ? '<span class="badge warn">Maintenance</span>' : '' ?></td>
            <td><?= $d['has_opt_out'] ? 'Signed' : '–' ?></td>
            <td><?= $d['status'] === 'working' ? e(ShiftCalendar::status($d, $now)) : '–' ?></td>
            <td><a href="<?= e(url('/control/drivers/' . $d['driver_id'] . '/edit')) ?>">Edit</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
