<p><a href="<?= e(url('/my/bookings/' . $b['booking_ref'] . '/amend')) ?>">← Change again</a></p>
<h1>Check your changes</h1>
<?= \App\Core\View::partial('partials/amend_review', ['b' => $b, 'p' => $p, 'action' => '/my/bookings/' . $b['booking_ref'] . '/amend/confirm', 'staff' => false]) ?>
