<?php
/**
 * Journey form shared by the customer quote (US-11) and the Call Centre booking (US-08).
 * Variables: $places, $types, $action, optional $draft (to refill), $submitLabel,
 * $extraStop (show the extra stop field when amending, I4).
 */
$f = array_merge($draft['form'] ?? [], \App\Core\Session::get('_old', []));
$val = fn (string $k, $d = '') => $f[$k] ?? $d;
$service = $val('service', $_GET['service'] ?? 'standard');
$serviceNames = \App\Services\FareCalculator::SERVICES;
$selectPlace = function (string $name, $selected, string $empty) use ($places) {
    $html = '<select name="' . e($name) . '" id="' . e($name) . '"><option value="">' . e($empty) . '</option>';
    $groups = ['general' => 'Places', 'station' => 'Stations', 'airport' => 'Airports', 'hotel' => 'Hotels'];
    foreach ($groups as $type => $label) {
        $html .= '<optgroup label="' . e($label) . '">';
        foreach ($places as $p) {
            if ($p['place_type'] === $type) {
                $html .= '<option value="' . (int) $p['place_id'] . '"' . ((string) $selected === (string) $p['place_id'] ? ' selected' : '') . '>' . e($p['name'] . ' – ' . $p['area']) . '</option>';
            }
        }
        $html .= '</optgroup>';
    }
    return $html . '</select>';
};
$stops = (array) $val('stops', []);
?>
<form method="post" action="<?= e(url($action)) ?>" class="card" id="journey-form" novalidate>
    <?= csrf_field() ?>
    <label for="service">Service</label>
    <select name="service" id="service" data-toggle-service>
        <?php foreach ($serviceNames as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $service === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <?= error_for('service') ?>

    <div class="grid grid-2">
        <div>
            <label for="pickup_place_id">Pickup</label>
            <?= $selectPlace('pickup_place_id', $val('pickup_place_id'), 'Choose pickup') ?>
            <?= error_for('pickup_place_id') ?>
        </div>
        <div data-show-for="standard airport hotel">
            <label for="dropoff_place_id">Destination</label>
            <?= $selectPlace('dropoff_place_id', $val('dropoff_place_id'), 'Choose destination') ?>
            <?= error_for('dropoff_place_id') ?>
        </div>
    </div>

    <?php if (!empty($extraStop)): ?>
        <div data-show-for="standard airport hotel">
            <label for="via_place_id">Extra stop <span class="hint">– optional, on the way to the destination</span></label>
            <?= $selectPlace('via_place_id', $val('via_place_id'), 'No extra stop') ?>
            <?= error_for('via_place_id') ?>
        </div>
    <?php endif; ?>

    <div data-show-for="airport" class="extra-airport">
        <?= \App\Core\View::partial('partials/airport_fields', ['val' => $val]) ?>
    </div>

    <div data-show-for="daily_hire">
        <div class="grid grid-2">
            <div>
                <label for="hire_days">Length of hire</label>
                <select name="hire_days" id="hire_days">
                    <?php foreach (['0.5' => 'Half a day (4 hours)', '1' => '1 day (8 hours)', '2' => '2 days', '3' => '3 days', '4' => '4 days', '5' => '5 days', '6' => '6 days'] as $k => $l): ?>
                        <option value="<?= e($k) ?>" <?= (string) $val('hire_days', '1') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= error_for('hire_days') ?>
            </div>
            <div>
                <label for="hire_type">Type of hire</label>
                <select name="hire_type" id="hire_type">
                    <option value="london" <?= $val('hire_type') !== 'away' ? 'selected' : '' ?>>In London – driver and car go home each evening</option>
                    <option value="away" <?= $val('hire_type') === 'away' ? 'selected' : '' ?>>Trip away – driver stays overnight (max 6 days)</option>
                </select>
                <?= error_for('hire_type') ?>
            </div>
        </div>
        <label>Planned route <span class="hint">– places you plan to visit, in order; we work out the miles</span></label>
        <div class="grid grid-3">
            <?php for ($i = 0; $i < 3; $i++): ?>
                <?= $selectPlace("stops[$i]", $stops[$i] ?? '', 'Stop ' . ($i + 1)) ?>
            <?php endfor; ?>
        </div>
        <?= error_for('stops') ?>
        <label class="check"><input type="checkbox" name="return_to_start" value="1" <?= $val('return_to_start') ? 'checked' : '' ?>> Return to the pickup at the end</label>
    </div>

    <div class="grid grid-3">
        <div data-show-for="standard airport hotel">
            <label for="when">When</label>
            <select name="when" id="when" data-toggle-when>
                <option value="advance" <?= $val('when') !== 'asap' ? 'selected' : '' ?>>At a date and time</option>
                <option value="asap" <?= $val('when') === 'asap' ? 'selected' : '' ?>>As soon as possible</option>
            </select>
        </div>
        <div data-when="advance">
            <label for="date">Date</label>
            <input type="date" name="date" id="date" value="<?= e($val('date')) ?>">
            <?= error_for('date') ?>
        </div>
        <div data-when="advance">
            <label for="time">Time <span class="hint">(start time for daily hire)</span></label>
            <input type="time" name="time" id="time" value="<?= e($val('time')) ?>">
        </div>
    </div>

    <div class="grid grid-2">
        <div>
            <label for="passengers">Passengers</label>
            <input type="number" name="passengers" id="passengers" min="1" max="8" value="<?= e($val('passengers', '1')) ?>">
            <?= error_for('passengers') ?>
        </div>
        <div>
            <label for="cab_type">Cab type</label>
            <select name="cab_type" id="cab_type">
                <?php foreach ($types as $t): ?>
                    <option value="<?= e($t['type_code']) ?>" <?= $val('cab_type', 'SALOON') === $t['type_code'] ? 'selected' : '' ?>><?= e($t['name']) ?> – <?= (int) $t['seats'] ?> seats</option>
                <?php endforeach; ?>
            </select>
            <?= error_for('cab_type') ?>
        </div>
    </div>

    <div style="margin-top:1.2rem"><button class="btn accent"><?= e($submitLabel ?? 'Get my quote') ?></button></div>
</form>
<script src="<?= e(asset('js/app.js')) ?>"></script>
