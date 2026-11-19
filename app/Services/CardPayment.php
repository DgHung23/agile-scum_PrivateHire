<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\CardGateway;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/**
 * US-17 Pay by Card (F1, F4, F7, A1, NFR-12).
 * A new card is turned into a token by the provider; only the token, brand, last 4 digits and
 * expiry are kept. The card number and CVV are never stored or logged.
 */
final class CardPayment
{
    public const BRANDS = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'amex' => 'American Express', 'other' => 'Card'];

    public static function savedCards(int $customerId): array
    {
        return Database::all('SELECT * FROM payment_cards WHERE customer_id = ? ORDER BY is_default DESC, card_id DESC', [$customerId]);
    }

    /**
     * Resolve the card chosen on the payment form: a saved card or a new card.
     *
     * @return array{ok:bool, errors:array<string,string>, token?:string, card_id?:?int, new?:array}
     */
    public static function fromForm(array $in, int $customerId): array
    {
        $cardId = (int) ($in['card_id'] ?? 0);
        if ($cardId > 0) {
            $card = Database::one('SELECT * FROM payment_cards WHERE card_id = ? AND customer_id = ?', [$cardId, $customerId]);
            if (!$card) {
                return ['ok' => false, 'errors' => ['card_id' => 'Choose one of your cards.']];
            }
            return ['ok' => true, 'errors' => [], 'token' => $card['provider_token'], 'card_id' => $cardId];
        }
        $t = CardGateway::tokenise((string) ($in['card_number'] ?? ''), (string) ($in['card_expiry'] ?? ''), (string) ($in['card_cvv'] ?? ''), Clock::now());
        if (!$t['ok']) {
            return ['ok' => false, 'errors' => ['card_number' => $t['message']]];
        }
        return ['ok' => true, 'errors' => [], 'token' => $t['token'], 'card_id' => null, 'new' => $t];
    }

    /** A1: save only the token, brand, last 4 digits and expiry. */
    public static function saveCard(int $customerId, array $t): int
    {
        $first = !Database::value('SELECT 1 FROM payment_cards WHERE customer_id = ?', [$customerId]);
        return Database::insert('payment_cards', [
            'customer_id'    => $customerId,
            'provider_token' => $t['token'],
            'brand'          => $t['brand'],
            'last4'          => $t['last4'],
            'expiry_month'   => $t['exp_month'],
            'expiry_year'    => $t['exp_year'],
            'is_default'     => $first ? 1 : 0,
        ]);
    }

    public static function recordPayment(int $bookingId, ?int $cardId, string $purpose, int $amountPence, string $status, ?string $ref, string $direction = 'in'): int
    {
        return Database::insert('payments', [
            'booking_id'   => $bookingId,
            'card_id'      => $cardId,
            'method'       => 'card',
            'direction'    => $direction,
            'purpose'      => $purpose,
            'amount'       => Money::toDecimal($amountPence),
            'status'       => $status,
            'provider_ref' => $ref,
            'created_at'   => Clock::sql(),
        ]);
    }

    /**
     * F7: charge a later amount (waiting fee, overtime, extra miles) to the token stored on a
     * prepaid booking. A failed charge becomes an outstanding balance (F9).
     *
     * @return array{ok:bool, message:string}
     */
    public static function chargeLater(array $booking, int $amountPence, string $what): array
    {
        if ($amountPence <= 0) {
            return ['ok' => true, 'message' => ''];
        }
        $r = CardGateway::charge((string) $booking['payment_token'], $amountPence);
        self::recordPayment((int) $booking['booking_id'], null, 'later_charge', $amountPence, $r['ok'] ? 'succeeded' : 'failed', $r['ref'] ?? null);
        if (!$r['ok']) {
            // F9: a failed charge after the trip becomes an outstanding balance (US-65).
            BalanceService::record((int) $booking['customer_id'], (int) $booking['booking_id'], 'failed_charge', $amountPence);
            return ['ok' => false, 'message' => "The card was declined for the $what; it is recorded as an outstanding balance (F9)."];
        }
        return ['ok' => true, 'message' => ''];
    }

    public static function label(array $card): string
    {
        return sprintf('%s ending %s, expires %02d/%02d', self::BRANDS[$card['brand']] ?? 'Card', $card['last4'], $card['expiry_month'], $card['expiry_year'] % 100);
    }
}
