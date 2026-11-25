<?php
use App\Core\Money;
use App\Services\IncidentService;
$group = IncidentService::GROUPS[$i['incident_group']]['label'];
?>
<p><a href="<?= e(url('/control/incidents')) ?>">← Incidents</a></p>
<h1>Incident on <?= e($i['booking_ref']) ?></h1>
<div class="grid grid-2">
    <div class="card">
        <dl class="kv">
            <dt>Reported</dt><dd><?= e(dt($i['reported_at'], 'D j M H:i')) ?> by <?= e($i['driver_name']) ?><?= $i['registration_no'] ? ' (' . e($i['registration_no']) . ')' : '' ?></dd>
            <dt>Group</dt><dd><span class="badge err"><?= e($group) ?></span> <?= e($i['reason']) ?></dd>
            <dt>Trip</dt><dd><?= e(dt($i['pickup_at'], 'D j M H:i')) ?> · <?= e($i['pickup_address']) ?> → <?= e($i['dropoff_address'] ?? '') ?><br>
                Customer <?= e($i['customer_name']) ?> · <?= money(Money::toPence($i['total_amount'])) ?> (<?= $i['payment_option'] === 'pay_driver' ? 'pay the driver' : 'prepaid' ?>)</dd>
            <dt>Status when reported</dt><dd><?= e(\App\Models\Booking::STATUS_LABELS[$i['booking_status_at_report']]) ?></dd>
            <?php if ($i['resolution']): ?>
                <dt>Outcome</dt><dd>
                    <?= ['replaced' => 'A replacement took the trip at the same price.', 'customer_closed' => 'Closed as a customer incident: the booking is Completed, no refund.', 'refunded_no_evidence' => 'No evidence within 48 hours: the customer was refunded in full as if the company had cancelled.'][$i['resolution']] ?>
                </dd>
            <?php endif; ?>
            <?php if ($i['video_ref']): ?><dt>Evidence</dt><dd><?= e($i['video_ref']) ?> <span class="hint">attached <?= e(dt($i['evidence_attached_at'], 'D j M H:i')) ?></span></dd><?php endif; ?>
        </dl>
    </div>
    <div>
    <?php if ($i['incident_group'] !== 'customer' && $i['resolved_at'] === null): ?>
        <div class="card">
            <h2>Replace the <?= $i['incident_group'] === 'vehicle' ? 'car and driver' : 'driver' ?></h2>
            <p class="hint">The customer keeps the same price and gets the new driver details again (G3).<?= $i['incident_group'] === 'vehicle' && $i['reason'] === IncidentService::BREAKDOWN ? ' The broken-down car is now in Maintenance.' : '' ?></p>
            <?= error_for('driver_id') ?>
            <table class="data">
                <thead><tr><th>Driver</th><th>Cab</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($candidates as $c): ?>
                    <tr class="<?= $c['eligible'] ? '' : 'muted' ?>">
                        <td><?= e($c['driver']['full_name']) ?></td>
                        <td><?= $c['eligible'] ? e($c['vehicle']['registration_no']) . ($c['vehicle']['reserve'] ? ' (reserve)' : '') : e($c['reason']) ?></td>
                        <td><?php if ($c['eligible']): ?>
                            <form method="post" action="<?= e(url('/control/incidents/' . $i['incident_id'] . '/replace')) ?>"><?= csrf_field() ?><input type="hidden" name="driver_id" value="<?= (int) $c['driver']['driver_id'] ?>"><button class="btn small accent">Assign</button></form>
                        <?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="hint">No replacement? The booking is cancelled for the company (US-67, planned for a later release): call the customer.</p>
        </div>
    <?php elseif ($i['incident_group'] === 'customer' && $i['resolution'] === null): ?>
        <div class="card">
            <h2>Customer incident</h2>
            <p>The booking becomes Completed with no refund. <?= $i['payment_option'] === 'pay_driver' ? 'The fare nobody collected becomes an outstanding balance. ' : '' ?>The incident is added to the customer's profile. Evidence is due within 48 hours.</p>
            <form method="post" action="<?= e(url('/control/incidents/' . $i['incident_id'] . '/close')) ?>"><?= csrf_field() ?><button class="btn danger">End the trip as a customer incident</button></form>
        </div>
    <?php elseif ($i['resolution'] === 'customer_closed' && $i['resolved_at'] === null): ?>
        <div class="card">
            <h2>Attach the evidence</h2>
            <div class="alert warn">Due by <b><?= e(dt($i['evidence_due_at'], 'D j M H:i')) ?></b>. Without evidence by then the customer is refunded in full (M6).</div>
            <form method="post" action="<?= e(url('/control/incidents/' . $i['incident_id'] . '/evidence')) ?>" novalidate>
                <?= csrf_field() ?>
                <label for="video_ref">Video reference or file name</label>
                <input type="text" id="video_ref" name="video_ref" maxlength="255" value="<?= e((string) old('video_ref', '')) ?>">
                <?= error_for('video_ref') ?>
                <button class="btn accent">Attach evidence</button>
            </form>
        </div>
    <?php endif; ?>
    </div>
</div>
