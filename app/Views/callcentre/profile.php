<div class="spread">
    <h1><?= e($customer['full_name']) ?></h1>
    <form method="post" action="<?= e(url('/callcentre/end-call')) ?>"><?= csrf_field() ?><button class="btn small secondary">End call</button></form>
</div>
<div class="alert success">Verified for this call (<?= $call['how'] === 'otp' ? 'SMS code' : 'security questions' ?>) · channel: <?= $call['channel'] === 'walk_in' ? 'walk-in' : 'phone' ?></div>
<div class="grid grid-2">
    <div class="card">
        <dl class="kv">
            <?php if ($incidents): ?><dt>Incidents</dt><dd><?php foreach ($incidents as $inc): ?><span class="badge err"><?= e($inc['reason']) ?></span> on <?= e($inc['booking_ref']) ?>, <?= e(dt($inc['reported_at'], 'j M Y')) ?><br><?php endforeach; ?></dd><?php endif; ?>
            <dt>Mobile</dt><dd><?= e($customer['mobile']) ?></dd>
            <dt>Email</dt><dd><?= e($customer['email'] ?? '–') ?></dd>
            <dt>Address</dt><dd><?= e($customer['address_line']) ?>, <?= e($customer['postcode']) ?></dd>
            <dt>Account</dt><dd><?= $customer['password_hash'] ? 'Uses the app' : 'Created by staff (no app log-in yet)' ?></dd>
            <dt>Trips</dt><dd><?= (int) $stats['trips'] ?> booking(s), <?= (int) $stats['upcoming'] ?> upcoming<?= $stats['last_trip'] ? ', last trip ' . e(dt($stats['last_trip'], 'j M Y')) : '' ?></dd>
        </dl>
    </div>
    <div class="card">
        <h2>Next</h2>
        <?= \App\Core\View::partial('callcentre/profile_actions', ['customer' => $customer, 'owed' => $owed]) ?>
    </div>
</div>
