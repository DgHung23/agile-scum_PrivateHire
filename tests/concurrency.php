<?php
/**
 * TC-06 / TC-07 (D3): two customers try to book the last free cab at the same moment.
 * Runs two PHP processes in parallel against the real database; exactly one must succeed.
 *   C:\xampp\php\php.exe tests\concurrency.php
 * Rows created by the test are deleted at the end.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Clock;
use App\Core\Database;
use App\Services\BookingService;
use App\Services\QuoteService;

$now = new DateTimeImmutable('2026-12-09 12:00:00');
Clock::setFixed($now);
$tag = 'CONCURRENCY-TEST';

if (($argv[1] ?? '') === 'child') {
    // Wait for the agreed start time so both children hit the database together.
    $startAt = (float) $argv[2];
    while (microtime(true) < $startAt) {
        usleep(1000);
    }
    $r = (new QuoteService())->build([
        'service' => 'standard', 'pickup_place_id' => 1, 'dropoff_place_id' => 2, 'when' => 'advance',
        'date' => '2026-12-10', 'time' => '15:00', 'passengers' => 2, 'cab_type' => 'MPV',
    ], true, $now);
    $draft = $r['draft'];
    $draft['pickup_address'] = $tag;
    $res = (new BookingService())->create($draft, 1, ['channel' => 'online', 'notify_channel' => 'email', 'payment_option' => 'pay_driver']);
    echo json_encode(['ok' => $res['ok'], 'message' => $res['message']]), "\n";
    exit;
}

// Use up one of the two afternoon MPV pairs so only one is left.
Database::insert('bookings', [
    'booking_ref' => 'PHCONC01', 'customer_id' => 2, 'channel' => 'phone', 'booking_type' => 'advance',
    'service_type' => 'local', 'type_code' => 'MPV', 'pickup_address' => $tag, 'dropoff_address' => $tag,
    'pickup_at' => '2026-12-10 15:00:00', 'duration_minutes' => 40, 'passengers' => 1,
    'notify_channel' => 'sms', 'payment_option' => 'pay_driver', 'status' => 'confirmed', 'tariff_id' => 1,
    'base_fare' => '18.00', 'surcharges' => '0.00', 'online_discount' => '0.00', 'total_amount' => '18.00',
    'created_at' => $now->format('Y-m-d H:i:s'),
]);

$php = PHP_BINARY;
$startAt = microtime(true) + 1.5;
$procs = [];
for ($i = 0; $i < 2; $i++) {
    $procs[] = proc_open([$php, __FILE__, 'child', (string) $startAt], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
}
$results = [];
foreach ($procs as $i => $p) {
    $out = stream_get_contents($pipes[$i][1]);
    proc_close($p);
    foreach (explode("\n", trim($out)) as $line) {
        if (str_starts_with($line, '{')) {
            $results[] = json_decode($line, true);
        }
    }
}

$ok = count(array_filter($results, fn ($r) => $r['ok']));
foreach ($results as $i => $r) {
    printf("Customer %d: %s – %s\n", $i + 1, $r['ok'] ? 'BOOKED' : 'REFUSED', $r['message']);
}

// Clean up.
$ids = array_column(Database::all('SELECT booking_id FROM bookings WHERE pickup_address = ?', [$tag]), 'booking_id');
foreach ($ids as $id) {
    Database::query('DELETE FROM notifications WHERE booking_id = ?', [$id]);
    Database::query('DELETE FROM bookings WHERE booking_id = ?', [$id]);
}

echo $ok === 1 && count($results) === 2 ? "PASS  exactly one booking was made (D3)\n" : "FAIL  $ok bookings were made\n";
exit($ok === 1 ? 0 : 1);
