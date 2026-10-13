<?php
/** Customer app layout (Visitor and Customer). Works on a laptop and a phone-width screen (DoD S9). */
$customer = \App\Core\Auth::customer();
?>
<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($title ?? '') !== '' ? $title . ' · ' : '') ?>PrivateHire Cars</title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<?= \App\Core\View::partial('partials/devbar') ?>
<header class="topbar">
    <div class="inner">
        <a class="brand" href="<?= e(url('/')) ?>">PrivateHire<span>Cars</span></a>
        <nav aria-label="Main">
            <a href="<?= e(url('/quote')) ?>">Get a quote</a>
            <?php if ($customer): ?>
                <a href="<?= e(url('/my/bookings')) ?>">My bookings</a>
            <?php endif; ?>
        </nav>
        <div class="user">
            <?php if ($customer): ?>
                <span><?= e($customer['full_name']) ?></span>
                <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button class="link-btn" style="color:#e4eef1">Log out</button></form>
            <?php else: ?>
                <a href="<?= e(url('/login')) ?>">Log in</a>
                <a class="btn small accent" href="<?= e(url('/register')) ?>">Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<main class="container">
    <?= \App\Core\View::partial('partials/flash') ?>
    <?= $content ?>
</main>
<footer class="footer">PrivateHire Cars · London private hire since 2012 · Staff? <a href="<?= e(url('/staff/login')) ?>">Staff app</a></footer>
</body>
</html>
