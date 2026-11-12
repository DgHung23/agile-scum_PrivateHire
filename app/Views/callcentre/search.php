<h1>Identify caller</h1>
<?php if ($current): ?>
    <div class="alert info">A profile is open for the current call.
        <a href="<?= e(url('/callcentre/customers/' . $current['customer_id'])) ?>">Go back to it</a>, or end the call before the next caller.
        <form method="post" action="<?= e(url('/callcentre/end-call')) ?>" style="display:inline"><?= csrf_field() ?><button class="link-btn">End call</button></form>
    </div>
<?php endif; ?>
<p class="hint">General questions, prices and availability need no verification. To use an account or a booking, find the customer by mobile number and verify them (B1, B2).</p>
<form method="get" action="<?= e(url('/callcentre')) ?>" class="card narrow">
    <label for="mobile">Caller's mobile number</label>
    <input type="tel" id="mobile" name="mobile" value="<?= e($mobile) ?>" placeholder="07700 900201" autofocus>
    <label>Channel</label>
    <label class="check"><input type="radio" name="channel" value="phone" <?= $channel === 'phone' ? 'checked' : '' ?>> Phone call</label>
    <label class="check"><input type="radio" name="channel" value="walk_in" <?= $channel === 'walk_in' ? 'checked' : '' ?>> Walk-in at the office (B7)</label>
    <div style="margin-top:.8rem"><button class="btn">Search</button></div>
</form>

<?php if ($searched): ?>
    <?php if ($customer): ?>
        <div class="card narrow">
            <h2>Profile found</h2>
            <p>A profile exists for this number. Ask the caller the security questions before you give any details.</p>
            <a class="btn" href="<?= e(url('/callcentre/customers/' . $customer['customer_id'] . '/verify?channel=' . $channel)) ?>">Verify caller</a>
        </div>
    <?php else: ?>
        <div class="card narrow">
            <h2>No profile for this number</h2>
            <p>Create a profile for the caller; their mobile is checked with a code.</p>
            <a class="btn" href="<?= e(url('/callcentre/customers/new?mobile=' . urlencode($mobile) . '&channel=' . $channel)) ?>">Create customer profile</a>
        </div>
    <?php endif; ?>
<?php endif; ?>
