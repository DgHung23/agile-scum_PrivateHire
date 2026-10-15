<?php
declare(strict_types=1);

namespace App\Adapters;

use App\Core\Clock;
use App\Core\Database;

/**
 * Email and SMS adapter (DoD S8). The prototype does not send real messages: each message is
 * stored in the notifications table and shown in Dev tools > Simulated inbox. A real service
 * can replace deliver() later without changing the callers.
 *
 * A failed message is recorded and never breaks or cancels a booking (NFR-15).
 */
final class Messenger
{
    /** @param array{customer_id?:int|null, booking_id?:int|null, type?:string} $meta */
    public static function email(string $to, string $subject, string $body, array $meta = []): bool
    {
        return self::deliver('email', $to, $subject, $body, $meta);
    }

    public static function sms(string $to, string $body, array $meta = []): bool
    {
        return self::deliver('sms', $to, null, $body, $meta);
    }

    private static function deliver(string $channel, string $to, ?string $subject, string $body, array $meta): bool
    {
        try {
            Database::insert('notifications', [
                'customer_id' => $meta['customer_id'] ?? null,
                'booking_id'  => $meta['booking_id'] ?? null,
                'channel'     => $channel,
                'type'        => $meta['type'] ?? 'general',
                'recipient'   => $to,
                'subject'     => $subject,
                'body'        => $body,
                'status'      => 'sent',
                'sent_at'     => Clock::sql(),
            ]);
            return true;
        } catch (\Throwable $e) {
            error_log('Messenger failed: ' . $e->getMessage());
            return false;
        }
    }
}
