<?php foreach (\App\Core\Session::takeFlash() as $type => $message): ?>
    <div class="alert <?= e($type) ?>" role="status"><?= e($message) ?></div>
<?php endforeach; ?>
