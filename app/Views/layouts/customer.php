<?php
/**
 * Customer app layout (Visitor and Customer). Works on a laptop and a phone-width screen (DoD S9).
 * Optional view data: $landing (full-width page, no container), $description, $head (extra <head> tags),
 * $credits (photo credit line for the footer), $closing (a partial shown at the top of the footer).
 */
$customer = \App\Core\Auth::customer();
$here = '/' . trim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
$navLink = static function (string $path, string $label) use ($here): string {
    $on = $here === $path || str_starts_with($here, $path . '/');
    return '<a href="' . e(url($path)) . '"' . ($on ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
};
?>
<!doctype html>
<html lang="en-GB">
<head>
<?= \App\Core\View::partial('partials/head') ?>
    <title><?= e(($title ?? '') !== '' ? $title . ' · ' : '') ?>PrivateHire Cars</title>
    <meta name="description" content="<?= e($description ?? 'Fixed-price minicabs and airport transfers in London. Book online and save 15%.') ?>">
    <?= $head ?? '' ?>
</head>
<body class="site<?= !empty($landing) ? ' landing' : '' ?>">
<header class="topbar nav">
    <?= \App\Core\View::partial('partials/devbar') ?>
    <div class="inner">
        <a class="brand" href="<?= e(url('/')) ?>">PrivateHire<span>Cars</span></a>
        <nav aria-label="Main">
            <?= $navLink('/quote', 'Get a quote') ?>
            <?php if ($customer): ?>
                <?= $navLink('/my/bookings', 'My bookings') ?>
            <?php endif; ?>
        </nav>
        <div class="user">
            <?php if ($customer): ?>
                <span><?= e($customer['full_name']) ?></span>
                <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button class="link-btn">Log out</button></form>
            <?php else: ?>
                <a href="<?= e(url('/login')) ?>">Log in</a>
                <a class="btn small" href="<?= e(url('/register')) ?>">Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php if (!empty($landing)): ?>
<main id="top">
    <?= \App\Core\View::partial('partials/flash') ?>
    <?= $content ?>
</main>
<?php else: ?>
<main class="container">
    <?= \App\Core\View::partial('partials/flash') ?>
    <?= $content ?>
</main>
<?php endif; ?>
<footer class="footer<?= !empty($closing) ? ' closing' : '' ?>">
    <?= !empty($closing) ? \App\Core\View::partial($closing, get_defined_vars()) : '' ?>
    <div class="footer-inner">
        <div class="footer-cols">
            <div>
                <a class="brand" href="<?= e(url('/')) ?>">PrivateHire<span>Cars</span></a>
                <p>London private hire since 2012.<br>Fixed prices, licensed drivers.</p>
            </div>
            <div>
                <h4>Book</h4>
                <ul>
                    <li><a href="<?= e(url('/quote')) ?>">Get a quote</a></li>
                    <li><a href="<?= e(url($customer ? '/my/bookings' : '/login')) ?>"><?= $customer ? 'My bookings' : 'Log in' ?></a></li>
                    <?php if (!$customer): ?><li><a href="<?= e(url('/register')) ?>">Register</a></li><?php endif; ?>
                </ul>
            </div>
            <div>
                <h4>Rides</h4>
                <ul>
                    <li><a href="<?= e(url('/#services')) ?>">Airport transfers</a></li>
                    <li><a href="<?= e(url('/#services')) ?>">Daily hire</a></li>
                    <li><a href="<?= e(url('/#prices')) ?>">Cars and prices</a></li>
                </ul>
            </div>
            <div>
                <h4>Staff</h4>
                <ul>
                    <li><a href="<?= e(url('/staff/login')) ?>">Staff app</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-legal">
            <span>© <?= date('Y') ?> PrivateHire Cars</span>
            <?php if (!empty($credits)): ?><span><?= $credits ?></span><?php endif; ?>
        </div>
    </div>
</footer>
</body>
</html>
