<?php
/**
 * Closing row of the landing page, shown at the top of the dark footer (footer.closing).
 * Variables: $tariff (Tariff::current()).
 */
$t = $tariff;
$img = function (string $name, string $alt, string $sizes, bool $lazy = true, bool $has1280 = true): string {
    $src = fn (int $w) => e(asset("img/home/{$name}-{$w}.webp"));
    $set = $src(500) . ' 500w, ' . $src(960) . ' 960w' . ($has1280 ? ', ' . $src(1280) . ' 1280w' : '');
    return '<img src="' . $src(960) . '" srcset="' . $set . '" sizes="' . e($sizes) . '" alt="' . e($alt) . '"'
        . ($lazy ? ' loading="lazy"' : ' fetchpriority="high"') . ' decoding="async" data-source="stand-in">';
};
?>
<div class="lp-close">
    <div class="wrap lp-wrap lp-close__grid">
        <div class="lp-close__text">
            <h2>Book your next ride in London</h2>
            <p class="lp-sub">The price shows before you book. Online bookings get <?= (int) $t['online_discount_pct'] ?>% off.</p>
            <a class="btn large" href="<?= e(url('/quote')) ?>">Get a fixed price</a>
        </div>
        <div class="lp-close__photo" data-develop>
            <?= $img('night-street', 'Traffic light trails beside a red telephone box at night', '(max-width: 800px) 100vw, 50vw', true, false) ?>
        </div>
    </div>
</div>
<script>
  // Moment: the closing photograph develops once as it comes on screen (skipped with reduced motion).
  (function () {
    var el = document.querySelector('[data-develop]');
    if (!el || !('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    el.classList.add('is-waiting');
    new IntersectionObserver(function (entries, io) {
      if (entries[0].isIntersecting) { el.classList.add('is-developed'); io.disconnect(); }
    }, { threshold: 0.35 }).observe(el);
  })();
</script>
