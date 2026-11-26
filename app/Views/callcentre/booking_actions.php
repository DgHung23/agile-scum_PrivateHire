<?php
/** Actions allowed for the booking's status (US-05). Variables: $b. */
use App\Core\Clock;
use App\Services\CancellationService;

$terms = CancellationService::terms($b, Clock::now());
$byDay = $b['service_type'] === 'daily_hire' && $b['daily_hire_type'] === 'london' && in_array($b['status'], ['confirmed', 'driver_assigned', 'en_route'], true);
?>
<?php $amend = \App\Services\AmendmentService::terms($b, Clock::now()); ?>
<?php if ($amend['allowed']): ?>
    <p class="hint"><?= e($amend['message']) ?></p>
    <a class="btn" href="<?= e(url('/callcentre/bookings/' . $b['booking_ref'] . '/amend')) ?>">Amend for the customer</a>
<?php endif; ?>
<?php if ($terms['allowed'] || $byDay): ?>
    <p class="hint"><?= e($byDay ? 'A Daily hire in London is cancelled day by day.' : $terms['message']) ?></p>
    <a class="btn secondary" href="<?= e(url('/callcentre/bookings/' . $b['booking_ref'] . '/cancel')) ?>">Cancel for the customer</a>
<?php else: ?>
    <p class="muted"><?= e(in_array($b['status'], ['en_route', 'arrived', 'on_board'], true) ? $terms['message'] : 'No actions are available for this booking.') ?></p>
<?php endif; ?>
