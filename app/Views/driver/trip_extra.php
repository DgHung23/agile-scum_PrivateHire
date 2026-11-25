<?php
/** Payment collection on a pay-the-driver trip (US-22). Variables: $t, $now. */
use App\Core\Money;
use App\Services\DriverCollection;
use App\Services\TripStatusService;

if ($t['status'] !== 'completed' || ($t['payment_option'] !== 'pay_driver' && DriverCollection::prepaidShortfall($t) <= 0 && !DriverCollection::recorded((int) $t['booking_id']))) {
    return;
}
$paid = DriverCollection::recorded((int) $t['booking_id']);
$due = TripStatusService::amountDue($t);
$fees = $due - Money::toPence($t['total_amount']);
?>
<?php if ($paid): ?>
    <div class="alert success">Payment recorded: <?= money(Money::toPence($paid['amount'])) ?> by <?= $paid['method'] === 'cash' ? 'cash' : 'card in the car' ?>.</div>
<?php else: ?>
    <form method="post" action="<?= e(url('/driver/trips/' . $t['booking_id'] . '/payment')) ?>" class="card">
        <?= csrf_field() ?>
        <h2>Collect payment</h2>
        <table class="price-table">
            <tr><td>Booked fare</td><td><?= money(Money::toPence($t['total_amount'])) ?></td></tr>
            <?php if ($fees > 0): ?><tr><td>Waiting fee, overtime and extra miles</td><td><?= money($fees) ?></td></tr><?php endif; ?>
            <tr class="total"><td>Amount due</td><td><?= money($due) ?></td></tr>
        </table>
        <label class="check"><input type="radio" name="method" value="cash" checked> Cash</label>
        <label class="check"><input type="radio" name="method" value="card_in_car"> Card in the car</label>
        <label for="amount">Amount collected (£)</label>
        <input type="text" id="amount" name="amount" inputmode="decimal" value="<?= e(Money::toDecimal($due)) ?>">
        <?= error_for('amount') ?>
        <button class="btn accent block" style="margin-top:.8rem">Record payment</button>
    </form>
<?php endif; ?>
