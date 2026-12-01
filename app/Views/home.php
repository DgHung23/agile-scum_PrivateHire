<?php
/**
 * Landing page (service page). Fares come from the current tariff, so the page always matches the quote.
 * Variables: $tariff (Tariff::current()).
 * Photographs are stand-ins from Wikimedia Commons until the company's own are shot (credits in the footer).
 */
$t = $tariff;
$pct = fn (int $factor) => '+' . ($factor - 100) . '%';
$img = function (string $name, string $alt, string $sizes, bool $lazy = true, bool $has1280 = true): string {
    $src = fn (int $w) => e(asset("img/home/{$name}-{$w}.webp"));
    $set = $src(500) . ' 500w, ' . $src(960) . ' 960w' . ($has1280 ? ', ' . $src(1280) . ' 1280w' : '');
    return '<img src="' . $src(960) . '" srcset="' . $set . '" sizes="' . e($sizes) . '" alt="' . e($alt) . '"'
        . ($lazy ? ' loading="lazy"' : ' fetchpriority="high"') . ' decoding="async" data-source="stand-in">';
};
?>
<section class="lp-hero" data-enter>
    <div class="wrap lp-wrap lp-hero__grid">
        <div class="lp-hero__text">
            <p class="lp-notice">London private hire since 2012</p>
            <h1>Fixed-price minicabs across London</h1>
            <p class="lp-lead">See the price before you book, save <?= (int) $t['online_discount_pct'] ?>% when you book online, and get your driver’s name and car by text before pick-up.</p>
            <div class="lp-actions">
                <a class="btn large" href="<?= e(url('/quote')) ?>">Get a fixed price</a>
                <a class="btn large secondary" href="#prices">See the fares</a>
            </div>
        </div>
        <div class="lp-hero__visual">
            <?= $img('cabin', 'Cream leather seats in the back of a people carrier', '(max-width: 800px) 100vw, 70vw', false) ?>
            <div class="lp-float">
                <span class="lp-dot" aria-hidden="true"></span>
                <div><b>Heathrow, Gatwick and City</b><span>We track your flight’s landing time</span></div>
            </div>
        </div>
    </div>
</section>

<section class="lp-section" id="services">
    <div class="wrap lp-wrap lp-split">
        <div class="lp-split__text">
            <h2>Minicab rides and airport transfers</h2>
            <p class="lp-sub">One fare table for every trip. Your price is fixed when you book.</p>
            <ul class="lp-rows">
                <li><span class="lp-rows__name">Local and long distance</span><p>Door to door, in London and beyond</p><span class="lp-rows__value">from <?= money($t['minimum_fare']) ?></span></li>
                <li><span class="lp-rows__name">Airport transfers</span><p>Heathrow, Gatwick and City, timed to your landing</p><span class="lp-rows__value">+<?= money($t['airport_fee']) ?></span></li>
                <li><span class="lp-rows__name">Meet and greet</span><p>Your driver waits at arrivals with your name</p><span class="lp-rows__value">+<?= money($t['meet_greet_fee']) ?></span></li>
                <li><span class="lp-rows__name">Hotel transfers</span><p>To or from your hotel at the distance fare</p><span class="lp-rows__value">by the mile</span></li>
                <li><span class="lp-rows__name">Daily hire</span><p>A car and driver for half a day or more</p><span class="lp-rows__value">from <?= money($t['half_day_rate']) ?></span></li>
            </ul>
            <a class="lp-link" href="<?= e(url('/quote?service=airport')) ?>">Price an airport transfer</a>
        </div>
        <div class="lp-frame lp-frame--tall">
            <?= $img('luggage', 'A suitcase lifted into the boot of a car', '(max-width: 800px) 100vw, 70vw') ?>
        </div>
    </div>
</section>

<section class="lp-section lp-section--soft" id="how">
    <div class="wrap lp-wrap">
        <div class="lp-head">
            <h2>Book a car in 3 steps</h2>
            <p class="lp-sub">No account needed to see the price.</p>
        </div>
        <ol class="lp-steps">
            <li class="lp-step">
                <span class="lp-step__num">1</span>
                <h3>Get a fixed price</h3>
                <p>Choose pick-up, destination and time. The price shows before you book.</p>
                <div class="lp-step__photo"><?= $img('westminster', 'Westminster Bridge over the Thames at dusk', '(max-width: 800px) 100vw, (max-width: 1279px) 40vw, 30vw') ?></div>
            </li>
            <li class="lp-step">
                <span class="lp-step__num">2</span>
                <h3>Pay online or in the car</h3>
                <p>Pay by card when you book, or pay the driver at the end.</p>
                <div class="lp-step__photo"><?= $img('back-seat', 'The back seat of a saloon car', '(max-width: 800px) 100vw, (max-width: 1279px) 40vw, 30vw') ?></div>
            </li>
            <li class="lp-step">
                <span class="lp-step__num">3</span>
                <h3>Meet your driver</h3>
                <p>A text gives the driver’s name, registration, colour and make.</p>
                <div class="lp-step__photo"><?= $img('front-door', 'A London front door with window boxes', '(max-width: 800px) 100vw, (max-width: 1279px) 40vw, 30vw') ?></div>
            </li>
        </ol>
    </div>
</section>

<section class="lp-section" id="prices">
    <div class="wrap lp-wrap">
        <div class="lp-head">
            <h2>Cars and fares</h2>
            <p class="lp-sub">Prices in pounds, per car, not per seat. Book online for <?= (int) $t['online_discount_pct'] ?>% off.</p>
        </div>
        <div class="lp-prices">
            <div class="lp-price-card">
                <h3>Pick a car</h3>
                <ul class="lp-rows lp-rows--tight">
                    <li><span class="lp-rows__name">Saloon</span><p>Up to 4 passengers</p><span class="lp-rows__value">standard fare</span></li>
                    <li><span class="lp-rows__name">MPV</span><p>Up to 6 passengers</p><span class="lp-rows__value"><?= $pct($t['factors']['MPV']) ?></span></li>
                    <li><span class="lp-rows__name">Minibus</span><p>Up to 8 passengers</p><span class="lp-rows__value"><?= $pct($t['factors']['MINIBUS']) ?></span></li>
                </ul>
            </div>
            <div class="lp-price-card lp-price-card--dark">
                <h3>Saloon fares</h3>
                <table class="lp-fares">
                    <tr><td>First <?= (int) $t['first_tier_miles'] ?> miles</td><td><?= money($t['first_tier_rate']) ?> a mile</td></tr>
                    <tr><td>Each mile after that</td><td><?= money($t['second_tier_rate']) ?> a mile</td></tr>
                    <tr><td>Shortest trip</td><td><?= money($t['minimum_fare']) ?></td></tr>
                    <tr><td>Half day, <?= (int) $t['half_day_included_miles'] ?> miles included</td><td><?= money($t['half_day_rate']) ?></td></tr>
                    <tr><td>Full day, <?= (int) $t['day_included_miles'] ?> miles included</td><td><?= money($t['day_rate']) ?></td></tr>
                </table>
                <a class="btn large" href="<?= e(url('/quote')) ?>">Get a fixed price</a>
            </div>
        </div>
    </div>
</section>

<section class="lp-section lp-section--soft" id="questions">
    <div class="wrap lp-wrap lp-split">
        <div class="lp-split__text">
            <h2>Questions before you book</h2>
            <p class="lp-sub">Short answers. The full terms show before you pay.</p>
            <div class="lp-frame lp-frame--wide">
                <?= $img('dashboard', 'A driver’s hands on the wheel and dashboard of a car', '(max-width: 800px) 100vw, 70vw') ?>
            </div>
        </div>
        <div class="lp-faq">
            <div class="lp-faq__item">
                <h3>Cancelling a booking</h3>
                <p>Yes. It is free more than 24 hours before pick-up, or within 5 minutes of booking. Inside 60 minutes there is a <?= money($t['cancel_fee']) ?> fee.</p>
            </div>
            <div class="lp-faq__item">
                <h3>Flight delays at the airport</h3>
                <p>We track your flight’s landing time, so the driver meets the flight you are on.</p>
            </div>
            <div class="lp-faq__item">
                <h3>Booking without an account</h3>
                <p>Not to see a price. You register with your mobile number to book and manage trips.</p>
            </div>
            <div class="lp-faq__item">
                <h3>Waiting time for the driver</h3>
                <p>The first 15 minutes are free, or 30 after an international flight lands. After that it is <?= money($t['waiting_fee_15m']) ?> for each 15 minutes.</p>
            </div>
        </div>
    </div>
</section>

