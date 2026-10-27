<?php /** Airport pickup fields (US-13). Variable: $val (form value getter). */ ?>
<p class="hint">For a pickup at the airport, enter your flight and choose the date and time it is due to land. We follow the real landing time, so a late flight does not cost you waiting time.</p>
<div class="grid grid-2">
    <div>
        <label for="flight_number">Flight number <span class="hint">(airport pickup only)</span></label>
        <input type="text" id="flight_number" name="flight_number" value="<?= e($val('flight_number')) ?>" placeholder="BA117" style="text-transform:uppercase">
        <?= error_for('flight_number') ?>
    </div>
    <div>
        <label>&nbsp;</label>
        <label class="check">
            <input type="checkbox" name="meet_greet" value="1" <?= $val('meet_greet') ? 'checked' : '' ?>>
            <span><b>Meet &amp; greet</b> (+£15) – your driver waits at arrivals with a name board and helps with your luggage</span>
        </label>
    </div>
</div>
