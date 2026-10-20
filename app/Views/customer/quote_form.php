<div class="steps"><span class="on">1 Journey</span><span>2 Quote</span><span>3 Book</span><span>4 Confirmed</span></div>
<h1>Get a fixed-price quote</h1>
<p class="muted">No account needed to see the price. Online bookings get 15% off.</p>
<?= \App\Core\View::partial('partials/journey_form', compact('places', 'types', 'action') + ['draft' => $draft, 'submitLabel' => 'Get my quote']) ?>
