<?php
declare(strict_types=1);

namespace App\Adapters;

/**
 * Simulated PayPal connector (DoD S8). The real system would send the customer to PayPal;
 * the prototype only checks the account name, so no real money moves.
 *
 * PayPal accounts for the demo:
 *   any other e-mail address        approved
 *   declined@paypal.example.test    declined by PayPal
 */
final class PayPalGateway
{
    /** @return array{ok:bool, ref:string, message:string} */
    public static function charge(string $account, int $amountPence): array
    {
        $account = strtolower(trim($account));
        if (!filter_var($account, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'ref' => '', 'message' => 'Enter the e-mail address of your PayPal account.'];
        }
        if ($amountPence <= 0) {
            return ['ok' => false, 'ref' => '', 'message' => 'There is nothing to pay.'];
        }
        if ($account === 'declined@paypal.example.test') {
            return ['ok' => false, 'ref' => '', 'message' => 'PayPal declined the payment. Try another account or pay by card.'];
        }
        return ['ok' => true, 'ref' => 'PP-' . strtoupper(substr(bin2hex(random_bytes(6)), 0, 10)), 'message' => 'Paid with PayPal.'];
    }
}
