<?php
/** Driver view: sized for a phone (NFR-10). */
$staff = \App\Core\Auth::staff();
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($title ?? '') !== '' ? $title . ' · ' : '') ?>Driver · PrivateHire Cars</title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="driver-shell">
    <header class="driver-top">
        <a class="brand" href="<?= e(url('/driver')) ?>" style="font-size:1rem">PrivateHire<span>Driver</span></a>
        <?php if ($staff): ?>
            <form method="post" action="<?= e(url('/staff/logout')) ?>" style="margin:0">
                <?= csrf_field() ?><button class="link-btn"><?= e($staff['full_name']) ?> · Log out</button>
            </form>
        <?php endif; ?>
    </header>
    <main class="driver-main">
        <?= \App\Core\View::partial('partials/flash') ?>
        <?= $content ?>
    </main>
    <?= \App\Core\View::partial('partials/devbar') ?>
</div>
</body>
</html>
