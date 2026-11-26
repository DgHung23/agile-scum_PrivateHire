<?php
/** Actions on a customer's own booking (US-35). Variables: $b. */
use App\Core\Clock;
use App\Services\CancellationService;

$terms = CancellationService::terms($b, Clock::now());
$byDay = $b['service_type'] === 'daily_hire' && $b['daily_hire_type'] === 'london' && in_array($b['status'], ['confirmed', 'driver_assigned', 'en_route'], true);
?>
<?php $amend = \App\Services\AmendmentService::terms($b, Clock::now()); ?>
<?php if ($amend['allowed']): ?>
    <div class="card">
        <h2>Amend</h2>
        <p class="hint"><?= e($amend['message']) ?></p>
        <a class="btn secondary" href="<?= e(url('/my/bookings/' . $b['booking_ref'] . '/amend')) ?>">Amend booking</a>
    </div>
<?php endif; ?>
<?php if ($terms['allowed'] || $byDay): ?>
    <div class="card">
        <h2>Cancel</h2>
        <p class="hint"><?= e($byDay ? 'A Daily hire in London is cancelled day by day.' : $terms['message']) ?></p>
        <a class="btn secondary" href="<?= e(url('/my/bookings/' . $b['booking_ref'] . '/cancel')) ?>">Cancel booking</a>
    </div>
<?php elseif (in_array($b['status'], ['en_route', 'arrived'], true)): ?>
    <div class="card"><p class="hint"><?= e($terms['message']) ?></p></div>
<?php endif; ?>
