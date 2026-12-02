<?php
/** Journey summary and price breakdown (from US-15). Variable: $draft */
$q = $draft['quote'];
?>
<dl class="kv">
    <dt>Service</dt><dd><?= e(\App\Services\FareCalculator::SERVICES[$draft['service']] ?? $draft['service']) ?><?php if ($draft['service'] === 'standard'): ?> (<?= $q['service_type'] === 'local' ? 'Local' : 'Long distance' ?>)<?php endif; ?></dd>
    <dt>Pickup</dt><dd><?= e($draft['pickup_address']) ?></dd>
    <?php if ($draft['service'] === 'daily_hire'): ?>
        <dt>Planned route</dt><dd><?= e($draft['planned_itinerary']) ?></dd>
        <dt>Hire</dt><dd><?= e($draft['hire_days'] == 0.5 ? 'Half a day' : $draft['hire_days'] . ' day(s)') ?>, <?= $draft['hire_type'] === 'away' ? 'trip away' : 'in London' ?></dd>
        <dt>Planned miles</dt><dd><?= e($draft['planned_miles']) ?></dd>
    <?php else: ?>
        <?php if (!empty($draft['via_address'])): ?><dt>Extra stop</dt><dd><?= e($draft['via_address']) ?></dd><?php endif; ?>
        <dt>Destination</dt><dd><?= e($draft['dropoff_address']) ?></dd>
        <dt>Distance</dt><dd><?= e($draft['miles']) ?> miles</dd>
    <?php endif; ?>
    <dt>When</dt><dd><?= $draft['when'] === 'asap' ? 'As soon as possible (about ' . \App\Services\QuoteService::ASAP_ETA_MINUTES . ' minutes)' : e(dt($draft['pickup_at'])) ?></dd>
    <?php if (!empty($draft['flight_number'])): ?><dt>Flight</dt><dd><?= e($draft['flight_number']) ?></dd><?php endif; ?>
    <dt>Cab</dt><dd><?= e($draft['cab_name']) ?>, <?= (int) $draft['passengers'] ?> passenger(s)</dd>
</dl>
<table class="price-table" style="margin-top:1rem">
    <?php foreach ($q['lines'] as [$label, $amount]): ?>
        <tr><td><?= e($label) ?></td><td><?= money($amount) ?></td></tr>
    <?php endforeach; ?>
    <tr class="total"><td>Total (fixed price)</td><td><?= money($q['total']) ?></td></tr>
</table>
