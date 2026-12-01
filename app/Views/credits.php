<?php /** Photo credits for the landing page. Variables: $photos (name, licence, source page). */ ?>
<div class="narrow">
    <h1>Photo credits</h1>
    <p>The photographs on the home page come from Wikimedia Commons and are used under the licences below.</p>
    <table class="data">
        <thead><tr><th>Photographer</th><th>Licence</th><th>Source</th></tr></thead>
        <tbody>
        <?php foreach ($photos as [$name, $licence, $page]): ?>
            <tr><td><?= e($name) ?></td><td><?= e($licence) ?></td><td><a href="<?= e($page) ?>" rel="noopener">Wikimedia Commons</a></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
