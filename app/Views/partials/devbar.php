<?php if (config('dev_tools')): ?>
    <div class="dev-bar">
        Prototype: payments, SMS and GPS are simulated.
        <a href="<?= e(url('/dev')) ?>">Dev tools</a>
    </div>
<?php endif; ?>
