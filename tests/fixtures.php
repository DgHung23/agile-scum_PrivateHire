<?php
declare(strict_types=1);

use App\Core\Database;

/**
 * Database fixtures for integration tests. Tests run inside a transaction that is rolled back,
 * so the demo data is never changed. Bookings made while trying the app are removed inside the
 * transaction first, so every test starts from the seeded fleet with no trips.
 */
function with_rollback(callable $fn): void
{
    $pdo = Database::pdo();
    $pdo->beginTransaction();
    try {
        foreach (['incidents', 'booking_changes', 'notifications', 'booking_fees', 'outstanding_balances', 'payment_links', 'payments', 'booking_legs', 'bookings'] as $table) {
            $pdo->exec("DELETE FROM $table" . ($table === 'notifications' ? ' WHERE booking_id IS NOT NULL' : ''));
        }
        $fn();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

/** Insert a booking with sensible defaults; returns booking_id. */
function make_booking(array $over = []): int
{
    static $n = 0;
    $n++;
    $row = array_merge([
        'booking_ref'      => 'TST' . str_pad((string) $n, 5, '0', STR_PAD_LEFT) . random_int(10, 99),
        'customer_id'      => 1,
        'channel'          => 'online',
        'booking_type'     => 'advance',
        'service_type'     => 'local',
        'type_code'        => 'SALOON',
        'pickup_address'   => 'Test pickup',
        'dropoff_address'  => 'Test destination',
        'pickup_at'        => '2026-12-10 15:00:00',
        'duration_minutes' => 30,
        'passengers'       => 1,
        'notify_channel'   => 'email',
        'payment_option'   => 'pay_driver',
        'status'           => 'confirmed',
        'tariff_id'        => 1,
        'base_fare'        => '18.00',
        'surcharges'       => '0.00',
        'online_discount'  => '2.70',
        'total_amount'     => '15.30',
        'created_at'       => '2026-12-01 10:00:00',
    ], $over);
    return Database::insert('bookings', $row);
}
