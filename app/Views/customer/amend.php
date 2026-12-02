<p><a href="<?= e(url('/my/bookings/' . $b['booking_ref'])) ?>">← Booking <?= e($b['booking_ref']) ?></a></p>
<h1>Amend booking <?= e($b['booking_ref']) ?></h1>
<div class="alert <?= $terms['stage'] === 'on_the_way' ? 'warn' : 'info' ?>"><?= e($terms['message']) ?></div>
<?= \App\Core\View::partial('partials/journey_form', compact('places', 'types', 'draft') + ['action' => '/my/bookings/' . $b['booking_ref'] . '/amend', 'submitLabel' => 'See the new price', 'extraStop' => true]) ?>
<p class="hint">The reference <b><?= e($b['booking_ref']) ?></b> stays the same. The price is worked out with the tariff that applied when you booked.</p>
