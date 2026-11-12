<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Session;

/**
 * US-04 Identify Caller (B1, B2, B7, N2).
 * To use an account or a booking the caller answers three questions: full name, address or
 * postcode, date of last trip. 2 of 3 correct opens the profile; a customer with no trips needs
 * both name and address. Otherwise an OTP to the registered mobile can open it.
 * The opened profile is remembered for this call only (in the staff member's session).
 */
final class CallerVerification
{
    public const SESSION_KEY = 'cc_call';

    /** @return array{passed:bool, score:int, checks:array<string,bool>, has_trips:bool} */
    public static function check(array $customer, array $answers): array
    {
        $lastTrip = Database::value(
            "SELECT DATE(MAX(pickup_at)) FROM bookings WHERE customer_id = ? AND status = 'completed'",
            [$customer['customer_id']]
        );
        $checks = [
            'name'      => self::same($answers['full_name'] ?? '', $customer['full_name']),
            'address'   => self::addressMatches($answers['address'] ?? '', $customer),
            'last_trip' => $lastTrip !== null && trim((string) ($answers['last_trip'] ?? '')) === $lastTrip,
        ];
        $score = count(array_filter($checks));
        $passed = $lastTrip === null ? ($checks['name'] && $checks['address']) : $score >= 2;
        return ['passed' => $passed, 'score' => $score, 'checks' => $checks, 'has_trips' => $lastTrip !== null];
    }

    /** Open the profile for the rest of this call. */
    public static function open(int $customerId, string $channel, string $how): void
    {
        Session::set(self::SESSION_KEY, [
            'customer_id' => $customerId,
            'channel'     => $channel === 'walk_in' ? 'walk_in' : 'phone',
            'how'         => $how,
            'at'          => Clock::sql(),
        ]);
    }

    /** The customer whose profile is open in this call, if any. */
    public static function current(): ?array
    {
        return Session::get(self::SESSION_KEY);
    }

    public static function isOpen(int $customerId): bool
    {
        $c = self::current();
        return $c !== null && (int) $c['customer_id'] === $customerId;
    }

    public static function end(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    private static function same(string $a, string $b): bool
    {
        $norm = fn (string $s) => preg_replace('/[^a-z]/', '', strtolower($s));
        return $norm($a) !== '' && $norm($a) === $norm($b);
    }

    /** The address answer matches when it contains the postcode or the first address line. */
    private static function addressMatches(string $answer, array $c): bool
    {
        $norm = fn (?string $s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
        $a = $norm($answer);
        if ($a === '') {
            return false;
        }
        $postcode = $norm($c['postcode']);
        $line = $norm($c['address_line']);
        return ($postcode !== '' && str_contains($a, $postcode)) || ($line !== '' && (str_contains($a, $line) || str_contains($line, $a) && strlen($a) >= 6));
    }
}
