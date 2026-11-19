<?php use App\Services\BalanceService; ?>
<div class="narrow" style="margin:0 auto">
    <h1>Receipt <?= e($receipt['ref']) ?></h1>
    <div class="card">
        <dl class="kv">
            <dt>Paid on</dt><dd><?= e(dt($receipt['paid_at'], 'j M Y H:i')) ?></dd>
            <dt>Paid by</dt><dd><?= $receipt['method'] === 'paypal' ? 'PayPal' : 'Card' ?></dd>
            <dt>Total</dt><dd><b><?= money($receipt['total']) ?></b></dd>
        </dl>
        <table class="data">
            <thead><tr><th>Booking</th><th>Reason</th><th>Amount</th></tr></thead>
            <tbody>
            <?php foreach ($receipt['rows'] as $r): ?>
                <tr>
                    <td><?= e($r['booking_ref']) ?></td>
                    <td><?= e(BalanceService::REASONS[$r['reason']] ?? $r['reason']) ?></td>
                    <td><?= money(\App\Core\Money::toPence($r['amount'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="hint">A copy was sent to you. You can book again now.</p>
        <a class="btn accent" href="<?= e(url('/quote')) ?>">Book a ride</a>
    </div>
</div>
