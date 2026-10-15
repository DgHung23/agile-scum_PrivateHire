<h1>Dev tools</h1>
<p class="muted">Prototype only. Real payment, SMS, email, GPS and flight-tracking services are replaced by simulations.</p>

<div class="grid grid-2">
    <div class="card">
        <h2>Simulated clock</h2>
        <p>System time used by every business rule: <b><?= e($now->format('D j M Y, H:i')) ?></b>
            <?php if ($offset !== 0): ?><span class="badge warn"><?= $offset > 0 ? '+' : '' ?><?= e($offset) ?> min</span><?php endif; ?></p>
        <form method="post" action="<?= e(url('/dev/clock')) ?>" class="row">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" value="add">
            <?php foreach ([5, 15, 30, 60, 60 * 24] as $m): ?>
                <button class="btn small secondary" name="minutes" value="<?= $m ?>">+<?= $m >= 60 ? ($m / 60) . ' h' : $m . ' min' ?></button>
            <?php endforeach; ?>
        </form>
        <form method="post" action="<?= e(url('/dev/clock')) ?>" class="row" style="margin-top:.6rem">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" value="set">
            <input type="datetime-local" name="at" style="max-width:240px" required>
            <button class="btn small">Set clock</button>
        </form>
        <form method="post" action="<?= e(url('/dev/clock')) ?>" style="margin-top:.6rem">
            <?= csrf_field() ?>
            <input type="hidden" name="mode" value="reset">
            <button class="btn small secondary">Back to real time</button>
        </form>
    </div>
    <?= \App\Core\View::partial('dev/extra') ?>
</div>

<div class="card">
    <div class="spread">
        <h2 style="margin:0">Simulated inbox (email and SMS)</h2>
        <form method="get" action="<?= e(url('/dev')) ?>" class="row">
            <input type="text" name="to" value="<?= e($recipient) ?>" placeholder="Filter by email or mobile" style="max-width:240px">
            <button class="btn small secondary">Filter</button>
        </form>
    </div>
    <table class="data" style="margin-top:.8rem">
        <thead><tr><th>Sent</th><th>Channel</th><th>To</th><th>Type</th><th>Message</th></tr></thead>
        <tbody>
        <?php foreach ($messages as $m): ?>
            <tr>
                <td><?= e(dt($m['sent_at'], 'd M H:i:s')) ?></td>
                <td><span class="badge <?= $m['channel'] === 'sms' ? 'info' : '' ?>"><?= e(strtoupper($m['channel'])) ?></span></td>
                <td><?= e($m['recipient']) ?></td>
                <td><?= e($m['type']) ?></td>
                <td><?php if ($m['subject']): ?><b><?= e($m['subject']) ?></b><br><?php endif; ?><?= nl2br(e($m['body'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$messages): ?><tr><td colspan="5" class="muted">No messages yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
