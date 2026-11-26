<p><a href="<?= e(url('/callcentre/bookings/' . $b['booking_ref'] . '/amend')) ?>">← Change again</a></p>
<h1>Check the changes with the caller</h1>
<?= \App\Core\View::partial('partials/amend_review', ['b' => $b, 'p' => $p, 'action' => '/callcentre/bookings/' . $b['booking_ref'] . '/amend/confirm', 'staff' => true]) ?>
