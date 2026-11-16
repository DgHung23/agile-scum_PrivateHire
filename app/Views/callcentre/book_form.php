<p><a href="<?= e(url('/callcentre/customers/' . $customer['customer_id'])) ?>">← <?= e($customer['full_name']) ?></a></p>
<h1>Book a ride for <?= e($customer['full_name']) ?></h1>
<p class="hint">Same journey rules as online. Phone and walk-in bookings do not get the 15% online discount (B6).</p>
<?= \App\Core\View::partial('partials/journey_form', compact('places', 'types') + ['action' => '/callcentre/book/quote', 'draft' => $draft, 'submitLabel' => 'Price and check availability']) ?>
