<div class="steps"><span>1 Journey</span><span class="on">2 Quote</span><span>3 Book</span><span>4 Confirmed</span></div>
<h1>Your quote</h1>
<div class="grid grid-2">
    <div class="card">
        <?= \App\Core\View::partial('partials/quote_summary', ['draft' => $draft]) ?>
        <p class="muted" style="margin-top:.8rem">Fixed price: it does not change for traffic or busy times (E7).</p>
    </div>
    <div>
        <?php if ($availability && $availability['available']): ?>
            <div class="card">
                <h2>A <?= e(strtolower($draft['cab_name'])) ?> is available</h2>
                <p>You will be asked to log in or register when you book.</p>
                <a class="btn accent block" href="<?= e(url('/book')) ?>">Book this ride</a>
            </div>
        <?php else: ?>
            <div class="alert warn"><b>No cab is free for this trip.</b> <?= e($availability['reason'] ?? '') ?></div>
            <?php if ($alternatives && ($alternatives['times'] || $alternatives['types'])): ?>
                <div class="card">
                    <h3>Try instead</h3>
                    <ul>
                        <?php foreach ($alternatives['times'] as $t): ?>
                            <li>Same cab at <b><?= e($t->format('H:i')) ?></b> on <?= e($t->format('D j M')) ?></li>
                        <?php endforeach; ?>
                        <?php foreach ($alternatives['types'] as $t): ?>
                            <li>A <b><?= e($t['name']) ?></b> (<?= (int) $t['seats'] ?> seats) at the same time</li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        <a class="btn secondary" href="<?= e(url('/quote')) ?>">Change journey</a>
    </div>
</div>
