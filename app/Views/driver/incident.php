<p><a href="<?= e(url('/driver/trips/' . $t['booking_id'])) ?>">← Trip <?= e($t['booking_ref']) ?></a></p>
<h1>Report incident</h1>
<div class="alert danger"><b>If someone is injured or in danger, call 999 first.</b> Then report the incident here.</div>
<form method="post" action="<?= e(url('/driver/trips/' . $t['booking_id'] . '/incident')) ?>" class="card" novalidate>
    <?= csrf_field() ?>
    <?= error_for('reason') ?>
    <?php foreach ($groups as $key => $g): ?>
        <fieldset style="border:0;padding:0;margin:0 0 1rem">
            <legend><b><?= e($g['label']) ?></b></legend>
            <?php foreach ($g['reasons'] as $reason): ?>
                <label class="check"><input type="radio" name="reason" value="<?= e($reason) ?>" data-group="<?= e($key) ?>" <?= old('reason') === $reason ? 'checked' : '' ?>> <?= e($reason) ?></label>
            <?php endforeach; ?>
        </fieldset>
    <?php endforeach; ?>
    <input type="hidden" name="group" id="group" value="<?= e((string) old('group', '')) ?>">
    <?php if ($t['status'] === 'driver_assigned' || $t['status'] === 'en_route'): ?>
        <p class="hint">A customer incident can be reported once you have arrived at the pickup.</p>
    <?php endif; ?>
    <button class="btn danger block" style="font-size:1.1rem;padding:.9rem">Send to Control Centre</button>
</form>
<script>
document.querySelectorAll('input[name=reason]').forEach(function (r) {
    r.addEventListener('change', function () { document.getElementById('group').value = r.dataset.group; });
    if (r.checked) { document.getElementById('group').value = r.dataset.group; }
});
</script>
