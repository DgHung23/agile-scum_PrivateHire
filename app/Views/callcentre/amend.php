<p><a href="<?= e(url('/callcentre/bookings/' . $b['booking_ref'])) ?>">← Booking <?= e($b['booking_ref']) ?></a></p>
<h1>Amend <?= e($b['booking_ref']) ?> for the caller</h1>
<div class="alert <?= $terms['stage'] === 'on_the_way' ? 'warn' : 'info' ?>"><?= e($terms['message']) ?></div>
<?= \App\Core\View::partial('partials/journey_form', compact('places', 'types', 'draft') + ['action' => '/callcentre/bookings/' . $b['booking_ref'] . '/amend', 'submitLabel' => 'See the new price', 'extraStop' => true]) ?>
<p class="hint">The same rules apply as when the customer amends online. A reason is asked for before the change is saved.</p>
