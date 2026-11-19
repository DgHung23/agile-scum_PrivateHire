<?php use App\Core\Money; ?>
<h1><?= $link['purpose'] === 'balance' ? 'Balance payment link sent' : 'Payment link sent' ?></h1>
<div class="card narrow">
    <dl class="kv">
        <dt>Customer</dt><dd><?= e($customer['full_name']) ?>, <?= e($customer['mobile']) ?></dd>
        <dt>Amount</dt><dd><?= money(Money::toPence($link['amount'])) ?></dd>
        <dt>Expires</dt><dd><?= e(dt($link['expires_at'], 'H:i')) ?></dd>
        <dt>Status</dt><dd>
            <?php if ($link['status'] === 'paid'): ?>
                <span class="badge ok">Paid</span><?= $booking ? ' – booking <a href="' . e(url('/callcentre/bookings/' . $booking['booking_ref'])) . '"><b>' . e($booking['booking_ref']) . '</b></a>' : ' – the balance is cleared and the customer can book again' ?>
            <?php elseif ($link['status'] === 'sent'): ?>
                <span class="badge info">Waiting for the customer to pay</span>
            <?php else: ?>
                <span class="badge err"><?= e(ucfirst($link['status'])) ?></span> – <?= $link['purpose'] === 'balance' ? 'nothing was charged' : 'no booking was made' ?>
            <?php endif; ?>
        </dd>
    </dl>
    <p class="hint">You never take card details on the phone (F3). This page refreshes every 15 seconds.</p>
    <?php if ($link['status'] !== 'paid'): ?>
        <div class="row">
            <form method="post" action="<?= e(url('/callcentre/links/' . $link['link_id'] . '/resend')) ?>"><?= csrf_field() ?><button class="btn small">Send a new link</button></form>
            <?php if ($canPayDriver && $link['purpose'] === 'booking'): ?>
                <form method="post" action="<?= e(url('/callcentre/links/' . $link['link_id'] . '/pay-driver')) ?>"><?= csrf_field() ?><button class="btn small secondary">Switch to pay the driver</button></form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
