<?php
/** Staff app layout: the side menu shows only the screens of the logged-in role (US-61). */
$staff = \App\Core\Auth::staff();
$menus = require APP_PATH . '/menus.php';
$items = $staff ? ($menus[$staff['role']] ?? []) : [];
$roleNames = ['callcentre' => 'Call Centre Staff', 'control' => 'Control Centre', 'driver' => 'Driver', 'manager' => 'Manager', 'admin' => 'Admin'];
$current = '/' . trim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($title ?? '') !== '' ? $title . ' · ' : '') ?>Staff · PrivateHire Cars</title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?php if (!empty($refresh)): ?><meta http-equiv="refresh" content="<?= (int) $refresh ?>"><?php endif; ?>
</head>
<body>
<?= \App\Core\View::partial('partials/devbar') ?>
<div class="staff-shell">
    <aside class="sidebar">
        <a class="brand" href="<?= e(url('/staff')) ?>">PrivateHire<span>Staff</span></a>
        <?php if ($staff): ?>
            <div class="who"><b><?= e($staff['full_name']) ?></b><?= e($roleNames[$staff['role']] ?? $staff['role']) ?></div>
            <?php foreach ($items as [$label, $path]): ?>
                <a class="item <?= $current === $path || str_starts_with($current, $path . '/') ? 'active' : '' ?>" href="<?= e(url($path)) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <form method="post" action="<?= e(url('/staff/logout')) ?>" style="margin-top:1rem">
                <?= csrf_field() ?><button class="btn small secondary">Log out</button>
            </form>
        <?php endif; ?>
    </aside>
    <main class="staff-main">
        <?= \App\Core\View::partial('partials/flash') ?>
        <?= $content ?>
    </main>
</div>
</body>
</html>
