<?php
/** US-35: cancellation time bands and their cost. Variables: $current (band label to highlight, optional). */
use App\Services\CancellationService;

$current = $current ?? '';
?>
<table class="data cancel-bands">
    <thead><tr><th>If you cancel</th><th>Cost</th></tr></thead>
    <tbody>
    <?php foreach (CancellationService::bands() as $band): ?>
        <tr<?= $band['when'] === $current ? ' class="current"' : '' ?>>
            <td><?= e($band['when']) ?><?= $band['when'] === $current ? ' <b>(now)</b>' : '' ?></td>
            <td><?= e($band['cost']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
