<h1>Incidents</h1>
<p class="hint">Incidents reported by drivers on assigned trips (H10). Driver and vehicle incidents need a replacement driver or car; customer incidents are about the fare (US-66).</p>
<?php if (!$incidents): ?>
    <div class="alert success">No incident is waiting for Control Centre.</div>
<?php else: ?>
    <table class="data">
        <thead><tr><th>Reported</th><th>Trip</th><th>Driver</th><th>Group</th><th>Reason</th><th>Reports by this driver</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($incidents as $i): ?>
            <tr class="late">
                <td><?= e(dt($i['reported_at'], 'D j M H:i')) ?></td>
                <td><b><?= e($i['booking_ref']) ?></b><br><span class="hint"><?= e(dt($i['pickup_at'], 'D j M H:i')) ?> · <?= e($i['pickup_address']) ?></span></td>
                <td><?= e($i['driver_name']) ?><?= $i['registration_no'] ? '<br><span class="hint">' . e($i['registration_no']) . '</span>' : '' ?></td>
                <td><span class="badge err"><?= e(\App\Services\IncidentService::GROUPS[$i['incident_group']]['label']) ?></span></td>
                <td><?= e($i['reason']) ?></td>
                <td><?= (int) ($counts[(int) $i['driver_id']] ?? 0) ?></td>
                <td><a class="btn small" href="<?= e(url('/control/incidents/' . $i['incident_id'])) ?>">Handle</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
