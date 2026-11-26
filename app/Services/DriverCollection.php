<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Models\Booking;

/**
 * US-22 Record Payment Collected (F5, F7, F8): the driver records the cash or card-in-car
 * payment of a pay-the-driver trip. The amount due is the fare plus later charges.
 */
final class DriverCollection
{
    public static function recorded(int $bookingId): ?array
    {
        return Database::one(
            "SELECT * FROM payments WHERE booking_id = ? AND method IN ('cash', 'card_in_car') AND direction = 'in' AND status = 'succeeded'",
            [$bookingId]
        );
    }

    /** What is still unpaid on a prepaid booking, for example a price increase while the driver was on the way (F8). */
    public static function prepaidShortfall(array $b): int
    {
        if ($b['payment_option'] !== 'prepay') {
            return 0;
        }
        $in = Money::toPence((string) Database::value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE booking_id = ? AND purpose = 'fare' AND direction = 'in' AND status = 'succeeded'", [$b['booking_id']]));
        $out = Money::toPence((string) Database::value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE booking_id = ? AND direction = 'refund' AND status = 'succeeded'", [$b['booking_id']]));
        return max(0, Money::toPence($b['total_amount']) - ($in - $out));
    }

    /** Collection is due once the passenger has been carried and the trip is closed. */
    public static function isDue(array $b): bool
    {
        return ($b['payment_option'] === 'pay_driver' || self::prepaidShortfall($b) > 0) && $b['status'] === 'completed' && !self::recorded((int) $b['booking_id']);
    }

    /** @return array{ok:bool, message:string} */
    public static function record(int $bookingId, int $driverId, string $method, string $amountInput): array
    {
        $b = Booking::find($bookingId);
        if (!$b || (int) $b['driver_id'] !== $driverId) {
            return ['ok' => false, 'message' => 'This is not your trip.'];
        }
        if (!self::isDue($b)) {
            return ['ok' => false, 'message' => 'There is no payment to record for this trip.'];
        }
        if (!in_array($method, ['cash', 'card_in_car'], true)) {
            return ['ok' => false, 'message' => 'Choose cash or card in the car.'];
        }
        $due = TripStatusService::amountDue($b);
        $amount = is_numeric($amountInput) ? Money::toPence($amountInput) : -1;
        if ($amount !== $due) {
            return ['ok' => false, 'message' => sprintf('The amount due is %s. Collect and record the full amount.', money($due))];
        }

        Database::transaction(function () use ($b, $driverId, $method, $amount) {
            Database::insert('payments', [
                'booking_id'             => $b['booking_id'],
                'method'                 => $method,
                'purpose'                => 'fare',
                'amount'                 => Money::toDecimal($amount),
                'status'                 => 'succeeded',
                'collected_by_driver_id' => $driverId,
                'created_at'             => Clock::sql(),
            ]);
            Database::update('bookings', ['payment_method' => $method], 'booking_id = ?', [$b['booking_id']]);
            Audit::log('payment_collected', 'booking', (int) $b['booking_id'], null, ['method' => $method, 'amount' => Money::toDecimal($amount)]);
        });
        return ['ok' => true, 'message' => sprintf('%s collected by %s recorded.', money($amount), $method === 'cash' ? 'cash' : 'card in the car')];
    }
}
