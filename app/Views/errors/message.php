<div class="card narrow">
    <h1><?= e($title ?? 'Something went wrong') ?></h1>
    <p><?= e($message ?? '') ?></p>
    <a class="btn secondary" href="javascript:history.back()">Go back</a>
</div>
