<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\CardGateway;
use App\Adapters\Messenger;
use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;

/**
 * US-21 Send Payment Link (F3, F4, F9, I9, NFR-12). Call Centre Staff never hear or type card
 * details: the caller gets an SMS link and pays on their own phone. The link expires after 30
 * minutes. The booking is created only when the payment succeeds, after availability is checked
 * again (D3, F1).
 */
final class PaymentLinkService
{
    public const EXPIRY_MINUTES = 30;

    /** Send a link for a new booking priced by staff (US-08). Returns the link id. */
    public static function sendForBooking(array $draft, int $customerId, string $channel, int $staffId, string $baseUrl): int
    {
        $customer = Database::one('SELECT * FROM customers WHERE customer_id = ?', [$customerId]);
        $token = bin2hex(random_bytes(24));
        $now = Clock::now();
        $id = Database::insert('payment_links', [
            'token'            => $token,
            'customer_id'      => $customerId,
            'purpose'          => 'booking',
            'quote_snapshot'   => json_encode(['draft' => $draft, 'channel' => $channel], JSON_UNESCAPED_UNICODE),
            'amount'           => Money::toDecimal($draft['quote']['total']),
            'expires_at'       => $now->modify('+' . self::EXPIRY_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
            'sent_by_staff_id' => $staffId,
            'created_at'       => $now->format('Y-m-d H:i:s'),
        ]);
        Messenger::sms(
            $customer['mobile'],
            sprintf('PrivateHire Cars: pay %s for your ride on %s here: %s/pay/%s (expires in %d minutes).',
                money($draft['quote']['total']), dt($draft['pickup_at'], 'D j M H:i'), $baseUrl, $token, self::EXPIRY_MINUTES),
            ['customer_id' => $customerId, 'type' => 'payment_link']
        );
        Audit::log('payment_link_sent', 'payment_link', $id, null, ['amount' => Money::toDecimal($draft['quote']['total'])], $staffId);
        return $id;
    }

    /** US-65: send the caller an SMS link to pay what they owe, by card on their own phone (F3, F9). */
    public static function sendForBalance(int $customerId, int $staffId, string $baseUrl): ?int
    {
        $owed = PaymentPolicy::owed($customerId);
        if ($owed <= 0) {
            return null;
        }
        $customer = Database::one('SELECT * FROM customers WHERE customer_id = ?', [$customerId]);
        $now = Clock::now();
        $token = bin2hex(random_bytes(24));
        $id = Database::insert('payment_links', [
            'token'            => $token,
            'customer_id'      => $customerId,
            'debt_id'          => Database::value("SELECT MIN(debt_id) FROM outstanding_balances WHERE customer_id = ? AND status = 'open'", [$customerId]),
            'purpose'          => 'balance',
            'amount'           => Money::toDecimal($owed),
            'expires_at'       => $now->modify('+' . self::EXPIRY_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
            'sent_by_staff_id' => $staffId,
            'created_at'       => $now->format('Y-m-d H:i:s'),
        ]);
        Messenger::sms(
            $customer['mobile'],
            sprintf('PrivateHire Cars: pay the %s you owe here: %s/pay/%s (expires in %d minutes).', money($owed), $baseUrl, $token, self::EXPIRY_MINUTES),
            ['customer_id' => $customerId, 'type' => 'payment_link']
        );
        Audit::log('payment_link_sent', 'payment_link', $id, 'balance', ['amount' => Money::toDecimal($owed)], $staffId);
        return $id;
    }

    /** The caller pays the balance from the link (US-65). A declined card keeps the link usable. */
    private static function payBalance(array $link, array $cardInput): array
    {
        $r = BalanceService::pay((int) $link['customer_id'], 'card', $cardInput, (int) $link['link_id']);
        if (!$r['ok']) {
            return ['ok' => false, 'message' => $r['message']];
        }
        Database::update('payment_links', ['status' => 'paid', 'paid_at' => Clock::sql()], 'link_id = ?', [$link['link_id']]);
        return ['ok' => true, 'message' => $r['message'], 'receipt_ref' => $r['receipt_ref']];
    }

    /** The link, with its status brought up to date (sent links expire after 30 minutes). */
    public static function find(string $token): ?array
    {
        $link = Database::one('SELECT * FROM payment_links WHERE token = ?', [$token]);
        return $link ? self::refresh($link) : null;
    }

    public static function findById(int $id): ?array
    {
        $link = Database::one('SELECT * FROM payment_links WHERE link_id = ?', [$id]);
        return $link ? self::refresh($link) : null;
    }

    private static function refresh(array $link): array
    {
        if ($link['status'] === 'sent' && $link['expires_at'] <= Clock::sql()) {
            Database::update('payment_links', ['status' => 'expired'], 'link_id = ?', [$link['link_id']]);
            $link['status'] = 'expired';
        }
        return $link;
    }

    /** Staff switch to another link or to pay the driver: the old link stops working. */
    public static function cancel(int $id): void
    {
        Database::query("UPDATE payment_links SET status = 'cancelled' WHERE link_id = ? AND status = 'sent'", [$id]);
    }

    /**
     * The caller pays on their phone. A declined card or a lost race creates no booking and the
     * link stays usable until it expires (F4).
     *
     * @return array{ok:bool, message:string, booking_ref?:string}
     */
    public static function pay(string $token, array $cardInput): array
    {
        $link = self::find($token);
        if (!$link || $link['status'] !== 'sent') {
            return ['ok' => false, 'message' => 'This payment link has expired or has already been used. Please call us for a new one.'];
        }
        if ($link['purpose'] === 'balance') {
            return self::payBalance($link, $cardInput);
        }
        $snap = json_decode($link['quote_snapshot'], true);
        $draft = $snap['draft'];
        $amount = Money::toPence($link['amount']);

        $card = CardGateway::tokenise((string) ($cardInput['card_number'] ?? ''), (string) ($cardInput['card_expiry'] ?? ''), (string) ($cardInput['card_cvv'] ?? ''), Clock::now());
        if (!$card['ok']) {
            return ['ok' => false, 'message' => $card['message']];
        }
        $hold = CardGateway::authorise($card['token'], $amount);
        if (!$hold['ok']) {
            return ['ok' => false, 'message' => $hold['message']];
        }

        $result = (new BookingService())->create($draft, (int) $link['customer_id'], [
            'channel'        => $snap['channel'],
            'staff_id'       => (int) $link['sent_by_staff_id'],
            'notify_channel' => 'sms',
            'payment_option' => 'prepay',
            'payment_method' => 'card',
            'payment_token'  => $card['token'],
            'charge'         => function (int $bookingId, int $total) use ($hold, $link) {
                $cap = CardGateway::capture($hold['auth']);
                if (!$cap['ok']) {
                    return $cap['message'];
                }
                CardPayment::recordPayment($bookingId, null, 'fare', $total, 'succeeded', $cap['ref']);
                Database::update('payment_links', ['status' => 'paid', 'paid_at' => Clock::sql(), 'booking_id' => $bookingId], 'link_id = ?', [$link['link_id']]);
                return null;
            },
        ]);
        if (!$result['ok']) {
            CardGateway::void($hold['auth']);
            return ['ok' => false, 'message' => $result['message']];
        }
        return ['ok' => true, 'message' => 'Payment received. Your booking is confirmed.', 'booking_ref' => $result['booking_ref']];
    }
}
