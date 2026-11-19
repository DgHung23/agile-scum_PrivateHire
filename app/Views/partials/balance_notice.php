<?php
/** Notice shown to a customer who owes money. Variable: $owed (pence). */
if (($owed ?? 0) > 0): ?>
    <div class="alert warn">
        You owe <b><?= money($owed) ?></b> from an earlier trip, so you cannot book or choose pay the driver until it is paid.
        <a href="<?= e(url('/my/balance')) ?>"><b>Pay now</b></a>
    </div>
<?php endif; ?>
