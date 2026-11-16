<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/**
 * Which payment options a customer may choose for a new booking: prepay by card (US-17) is
 * always offered.
 *
 * US-19 Choose Pay the Driver (F2): cash or card in the car, still with the 15% online discount.
 * Hidden when the customer must prepay (I9: 3 or more late cancellations or No-shows in the last
 * 3 months) or owes money (F9). Both blocks lift by themselves when the reason goes away.
 */
final class PaymentPolicy
{
    public const STRIKE_LIMIT = 3;
    public const STRIKE_MONTHS = 3;

    /** Late cancellations and No-shows in the last 3 months (I9). */
    public static function strikes(int $customerId): int
    {
        $since = Clock::now()->modify('-' . self::STRIKE_MONTHS . ' months')->format('Y-m-d H:i:s');
        return (int) Database::value(
            "SELECT COUNT(*) FROM bookings
              WHERE customer_id = ?
                AND ((status = 'cancelled' AND is_late_cancel = 1 AND cancelled_at >= ?)
                  OR (status = 'no_show' AND no_show_at >= ?))",
            [$customerId, $since, $since]
        );
    }

    /** Open outstanding balance in pence (F9). */
    public static function owed(int $customerId): int
    {
        return Money::toPence(Database::value("SELECT COALESCE(SUM(amount), 0) FROM outstanding_balances WHERE customer_id = ? AND status = 'open'", [$customerId]));
    }

    /** @return array{options:list<string>, message:string, strikes:int, owed:int} */
    public static function forCustomer(int $customerId): array
    {
        $options = self::prepayOptions();
        $strikes = self::strikes($customerId);
        $owed = self::owed($customerId);
        $message = '';

        if ($owed > 0) {
            $message = sprintf('Pay the driver is not available while you owe %s from an earlier trip. It comes back once the balance is paid.', money($owed));
        } elseif ($strikes >= self::STRIKE_LIMIT) {
            $message = sprintf('Pay the driver is not available because of %d late cancellations or No-shows in the last %d months. New bookings must be paid in advance; this lifts by itself when the count drops below %d.', $strikes, self::STRIKE_MONTHS, self::STRIKE_LIMIT);
        } else {
            $options[] = 'pay_driver';
        }
        return ['options' => $options, 'message' => trim($message), 'strikes' => $strikes, 'owed' => $owed];
    }

    /** Prepayment methods offered online: card (US-17). */
    private static function prepayOptions(): array
    {
        return ['card'];
    }

    /**
     * Options for a booking made by Call Centre Staff (US-08). Staff never take card details
     * (F3); pay the driver follows the same I9 and F9 blocks as online.
     *
     * @return array{options:list<string>, message:string, strikes:int, owed:int}
     */
    public static function forStaffBooking(int $customerId): array
    {
        $online = self::forCustomer($customerId);
        // The card option becomes a payment link the caller opens on their own phone (US-21).
        $options = array_values(array_map(fn ($o) => $o === 'card' ? 'link' : $o, $online['options']));
        $message = str_replace('while you owe', 'while the customer owes', $online['message']);
        if (!$options && $message === '') {
            $message = 'No payment option is available.';
        }
        return ['options' => $options, 'message' => $message, 'strikes' => $online['strikes'], 'owed' => $online['owed']];
    }
}
