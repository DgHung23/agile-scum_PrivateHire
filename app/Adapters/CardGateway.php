<?php
declare(strict_types=1);

namespace App\Adapters;

/**
 * Simulated card payment provider (F1, NFR-12). The real system would call the bank's
 * VISA Check / 3-D Secure service; the prototype behaves the same way without a network.
 *
 * Test cards (any future expiry, any 3-digit CVV, 4 digits for Amex):
 *   4242 4242 4242 4242  Visa, approved
 *   5555 5555 5555 4444  Mastercard, approved
 *   3782 822463 10005    American Express, approved
 *   4000 0000 0000 0002  declined by the bank
 *   4000 0000 0000 0341  approved now, but later charges on the saved token fail
 *
 * The card number never leaves this class: callers keep only the token, brand, last 4 digits
 * and expiry (A1, N3).
 */
final class CardGateway
{
    public const DECLINED = '4000000000000002';
    public const LATER_FAILS = '4000000000000341';

    /** @return array{ok:bool, message:string, token?:string, brand?:string, last4?:string, exp_month?:int, exp_year?:int} */
    public static function tokenise(string $number, string $expiry, string $cvv, \DateTimeImmutable $now): array
    {
        $number = preg_replace('/\D/', '', $number);
        if (strlen($number) < 13 || strlen($number) > 19 || !self::luhn($number)) {
            return ['ok' => false, 'message' => 'The card number is not valid.'];
        }
        $brand = self::brand($number);
        if (!preg_match('#^(\d{2})\s*/\s*(\d{2})$#', trim($expiry), $m) || (int) $m[1] < 1 || (int) $m[1] > 12) {
            return ['ok' => false, 'message' => 'Enter the expiry date as MM/YY.'];
        }
        $month = (int) $m[1];
        $year = 2000 + (int) $m[2];
        if ($year < (int) $now->format('Y') || ($year === (int) $now->format('Y') && $month < (int) $now->format('n'))) {
            return ['ok' => false, 'message' => 'This card has expired.'];
        }
        if (!preg_match($brand === 'amex' ? '/^\d{4}$/' : '/^\d{3}$/', $cvv)) {
            return ['ok' => false, 'message' => $brand === 'amex' ? 'Enter the 4-digit security code.' : 'Enter the 3-digit security code.'];
        }
        $flag = $number === self::DECLINED ? 'd' : ($number === self::LATER_FAILS ? 'f' : 'a');
        return [
            'ok'        => true,
            'message'   => '',
            'token'     => sprintf('tok_%s_%s_%s_%s', $brand, substr($number, -4), $flag, bin2hex(random_bytes(6))),
            'brand'     => $brand,
            'last4'     => substr($number, -4),
            'exp_month' => $month,
            'exp_year'  => $year,
        ];
    }

    /** VISA Check: the bank holds the amount on the card (F1). @return array{ok:bool, message:string, auth?:string} */
    public static function authorise(string $token, int $amountPence): array
    {
        if (self::flag($token) === 'd') {
            return ['ok' => false, 'message' => 'Your bank declined the card. Try another card or choose another way to pay.'];
        }
        return ['ok' => true, 'message' => '', 'auth' => 'auth_' . bin2hex(random_bytes(6))];
    }

    /** Take the held amount. */
    public static function capture(string $auth): array
    {
        return ['ok' => true, 'message' => '', 'ref' => 'ch_' . substr($auth, 5)];
    }

    /** Release a hold when the booking could not be made. */
    public static function void(string $auth): void
    {
    }

    /** Charge a saved token without the customer present (later charges, F7). */
    public static function charge(string $token, int $amountPence): array
    {
        if (in_array(self::flag($token), ['d', 'f'], true)) {
            return ['ok' => false, 'message' => 'The card was declined.'];
        }
        return ['ok' => true, 'message' => '', 'ref' => 'ch_' . bin2hex(random_bytes(6))];
    }

    /** Refund to the card that paid (F6). */
    public static function refund(string $chargeRef, int $amountPence): array
    {
        return ['ok' => true, 'message' => '', 'ref' => 're_' . bin2hex(random_bytes(6))];
    }

    public static function brand(string $number): string
    {
        if (preg_match('/^3[47]/', $number)) {
            return 'amex';
        }
        if ($number[0] === '4') {
            return 'visa';
        }
        if (preg_match('/^(5[1-5]|2[2-7])/', $number)) {
            return 'mastercard';
        }
        return 'other';
    }

    public static function luhn(string $number): bool
    {
        $sum = 0;
        $alt = false;
        for ($i = strlen($number) - 1; $i >= 0; $i--) {
            $d = (int) $number[$i];
            if ($alt) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    private static function flag(string $token): string
    {
        return explode('_', $token)[3] ?? 'a';
    }
}
