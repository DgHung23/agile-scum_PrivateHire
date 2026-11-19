<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\CardGateway;
use App\Adapters\Messenger;
use App\Adapters\PayPalGateway;
use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/**
 * US-65 Pay Outstanding Balance (F9, F7, F5, H10).
 *
 * A balance is created when a charge after the trip fails, when a customer who chose pay the
 * driver owes a cancellation fee or a No-show fare, or when the fare of a disruptive customer
 * could not be collected and there is evidence. While a balance is open the customer cannot
 * book (online, by phone or through a payment link) and cannot choose pay the driver. The
 * balance is paid in full, by card or PayPal in the app or by card through an SMS link (US-21),
 * and a receipt is issued.
 */
final class BalanceService
{
    public const REASONS = [
        'cancel_fee'    => 'Cancellation fee',
        'no_show'       => 'No-show fare',
        'failed_charge' => 'Charge after the trip that the card declined',
        'disruptive'    => 'Fare not collected after an incident',
    ];

    /** Record an amount the customer owes. Returns the balance id, or null when nothing is owed. */
    public static function record(int $customerId, int $bookingId, string $reason, int $pence, ?int $staffId = null): ?int
    {
        if ($pence <= 0 || !isset(self::REASONS[$reason])) {
            return null;
        }
        $id = Database::insert('outstanding_balances', [
            'customer_id' => $customerId,
            'booking_id'  => $bookingId,
            'reason'      => $reason,
            'amount'      => Money::toDecimal($pence),
            'created_at'  => Clock::sql(),
        ]);
        Audit::log('balance_recorded', 'outstanding_balance', $id, self::REASONS[$reason], ['booking_id' => $bookingId, 'amount' => Money::toDecimal($pence)], $staffId);
        return $id;
    }

    /** Open balances of a customer, oldest first, with the booking reference. */
    public static function open(int $customerId): array
    {
        return Database::all(
            "SELECT d.*, b.booking_ref FROM outstanding_balances d JOIN bookings b ON b.booking_id = d.booking_id
              WHERE d.customer_id = ? AND d.status = 'open' ORDER BY d.created_at, d.debt_id",
            [$customerId]
        );
    }

    public static function owed(int $customerId): int
    {
        return PaymentPolicy::owed($customerId);
    }

    /** The message that stops a new booking, or null when the customer owes nothing (F9). */
    public static function blockMessage(int $customerId, bool $forStaff = false): ?string
    {
        $owed = self::owed($customerId);
        if ($owed <= 0) {
            return null;
        }
        return $forStaff
            ? sprintf('This customer owes %s from an earlier trip, so no new booking can be made until it is paid. Offer to send a payment link by SMS.', money($owed))
            : sprintf('You owe %s from an earlier trip, so you cannot book until it is paid.', money($owed));
    }

    /**
     * Pay every open balance in full (F9). The customer pays once; each balance gets its own
     * payment record so that the booking it came from shows the payment.
     *
     * @param 'card'|'paypal' $method
     * @return array{ok:bool, message:string, errors?:array<string,string>, receipt_ref?:string}
     */
    public static function pay(int $customerId, string $method, array $input, ?int $linkId = null): array
    {
        $open = self::open($customerId);
        if (!$open) {
            return ['ok' => false, 'message' => 'You do not owe anything.'];
        }
        $total = self::owed($customerId);

        $cardId = null;
        $newCard = null;
        if ($method === 'paypal') {
            $r = PayPalGateway::charge((string) ($input['paypal_email'] ?? ''), $total);
            if (!$r['ok']) {
                return ['ok' => false, 'message' => $r['message'], 'errors' => ['paypal_email' => $r['message']]];
            }
            $ref = $r['ref'];
        } else {
            $card = CardPayment::fromForm($input, $customerId);
            if (!$card['ok']) {
                return ['ok' => false, 'message' => reset($card['errors']), 'errors' => $card['errors']];
            }
            $hold = CardGateway::authorise($card['token'], $total);
            if (!$hold['ok']) {
                return ['ok' => false, 'message' => $hold['message'], 'errors' => ['card_number' => $hold['message']]];
            }
            $cap = CardGateway::capture($hold['auth']);
            if (!$cap['ok']) {
                return ['ok' => false, 'message' => $cap['message'], 'errors' => ['card_number' => $cap['message']]];
            }
            $ref = $cap['ref'];
            $cardId = $card['card_id'];
            $newCard = $card['new'] ?? null;
        }

        $now = Clock::sql();
        Database::transaction(function () use ($open, $method, $cardId, $ref, $now, $customerId, $linkId) {
            foreach ($open as $d) {
                $paymentId = Database::insert('payments', [
                    'booking_id'   => $d['booking_id'],
                    'card_id'      => $cardId,
                    'method'       => $method,
                    'direction'    => 'in',
                    'purpose'      => 'balance',
                    'amount'       => $d['amount'],
                    'status'       => 'succeeded',
                    'provider_ref' => $ref,
                    'created_at'   => $now,
                ]);
                Database::update('outstanding_balances', ['status' => 'paid', 'paid_at' => $now, 'payment_id' => $paymentId], 'debt_id = ?', [$d['debt_id']]);
            }
            Audit::log('balance_paid', 'customer', $customerId, null, ['method' => $method, 'ref' => $ref, 'balances' => array_column($open, 'debt_id'), 'link_id' => $linkId], null);
        });
        if ($newCard && !empty($input['save_card'])) {
            CardPayment::saveCard($customerId, $newCard);
        }
        self::sendReceipt($customerId, $ref, $total, $method);
        return ['ok' => true, 'message' => sprintf('Thank you. %s paid. You can book again.', money($total)), 'receipt_ref' => $ref];
    }

    /** F5: the receipt for a balance payment, only for the customer who paid. */
    public static function receipt(int $customerId, string $ref): ?array
    {
        $rows = Database::all(
            "SELECT p.*, b.booking_ref, d.reason FROM payments p
               JOIN bookings b ON b.booking_id = p.booking_id
               JOIN outstanding_balances d ON d.payment_id = p.payment_id
              WHERE p.purpose = 'balance' AND p.provider_ref = ? AND b.customer_id = ? ORDER BY p.payment_id",
            [$ref, $customerId]
        );
        if (!$rows) {
            return null;
        }
        return ['ref' => $ref, 'method' => $rows[0]['method'], 'paid_at' => $rows[0]['created_at'], 'rows' => $rows,
                'total' => array_sum(array_map(fn ($r) => Money::toPence($r['amount']), $rows))];
    }

    private static function sendReceipt(int $customerId, string $ref, int $total, string $method): void
    {
        $c = Database::one('SELECT * FROM customers WHERE customer_id = ?', [$customerId]);
        $text = sprintf('PrivateHire Cars receipt %s: %s received for the balance you owed, paid by %s on %s. You can book again.',
            $ref, money($total), $method === 'paypal' ? 'PayPal' : 'card', dt(Clock::sql(), 'j M Y H:i'));
        if (!empty($c['email'])) {
            Messenger::email($c['email'], 'Receipt ' . $ref, $text, ['customer_id' => $customerId, 'type' => 'balance_receipt']);
        } else {
            Messenger::sms($c['mobile'], $text, ['customer_id' => $customerId, 'type' => 'balance_receipt']);
        }
    }
}
