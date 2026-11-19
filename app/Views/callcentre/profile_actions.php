<?php if (($owed ?? 0) > 0): ?>
    <div class="alert warn">The customer owes <b><?= money($owed) ?></b> from an earlier trip. No new booking can be made until it is paid.</div>
    <form method="post" action="<?= e(url('/callcentre/customers/' . $customer['customer_id'] . '/balance-link')) ?>">
        <?= csrf_field() ?>
        <button class="btn accent">Send a payment link for <?= money($owed) ?></button>
    </form>
<?php endif; ?>
<a class="btn" href="<?= e(url('/callcentre/customers/' . $customer['customer_id'] . '/bookings')) ?>">Find a booking</a>
<?php if (($owed ?? 0) <= 0): ?>
<a class="btn accent" href="<?= e(url('/callcentre/book')) ?>">Book a ride</a>
<?php endif; ?>
