<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Events;
use App\Core\Money;
use App\Models\Booking;
use DateTimeImmutable;

/**
 * US-12 Book a Ride: creates a Confirmed booking from a priced draft (QuoteService).
 * Used by the customer app and, later, by Call Centre Staff (US-08), so both channels share
 * the same rules.
 *
 * D3: availability is checked again at the moment of booking, inside one transaction that
 * locks the cabs of the booked type, so two customers can never take the last pair.
 */
final class BookingService
{
    public const MIN_ADVANCE_MINUTES = 30;
    public const MAX_ADVANCE_DAYS = 90;
    public const TAKEN = 'This cab has just been taken. Please choose another time or cab type.';

    public function __construct(private AvailabilityService $availability = new AvailabilityService())
    {
    }

    /** C3: an advance booking is at least 30 minutes and at most 90 days ahead. */
    public static function advanceWindowError(DateTimeImmutable $pickupAt, DateTimeImmutable $now): ?string
    {
        if ($pickupAt < $now->modify('+' . self::MIN_ADVANCE_MINUTES . ' minutes')) {
            return 'An advance booking must be at least ' . self::MIN_ADVANCE_MINUTES . ' minutes ahead. Choose a later time or book ASAP.';
        }
        if ($pickupAt > $now->modify('+' . self::MAX_ADVANCE_DAYS . ' days')) {
            return 'You can book up to ' . self::MAX_ADVANCE_DAYS . ' days ahead.';
        }
        return null;
    }

    /**
     * @param array $opts channel (online|phone|walk_in), staff_id, notify_channel (email|sms),
     *                    payment_option (prepay|pay_driver), payment_method, payment_token,
     *                    charge: optional callable(int $bookingId, int $amountPence): ?string run
     *                    after the second availability check; returning an error string or
     *                    throwing cancels the booking (F1).
     * @return array{ok:bool, message:string, booking_id?:int, booking_ref?:string}
     */
    public function create(array $draft, int $customerId, array $opts): array
    {
        if ($blocked = BalanceService::blockMessage($customerId, !empty($opts['staff_id']))) {
            return ['ok' => false, 'message' => $blocked];
        }
        $now = Clock::now();
        $asap = $draft['when'] === 'asap';
        $pickupAt = $asap
            ? $now->modify('+' . QuoteService::ASAP_ETA_MINUTES . ' minutes')
            : new DateTimeImmutable($draft['pickup_at']);
        if (!$asap && ($err = self::advanceWindowError($pickupAt, $now))) {
            return ['ok' => false, 'message' => $err];
        }

        $pdo = Database::pdo();
        $outer = $pdo->inTransaction();
        if (!$outer) {
            // Read the latest committed bookings after the lock is taken.
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        try {
            $result = Database::transaction(function () use ($draft, $customerId, $opts, $asap, $now, $pickupAt) {
                // D3: one booking at a time per cab type.
                Database::all('SELECT vehicle_id FROM vehicles WHERE type_code = ? FOR UPDATE', [$draft['cab_type']]);

                $start = $asap ? $now : $pickupAt;
                $windows = AvailabilityService::windows($start, (int) $draft['duration'], (float) ($draft['hire_days'] ?? 0));
                $check = $this->availability->check($draft['cab_type'], $windows, ($draft['hire_type'] ?? null) === 'away');
                if (!$check['available']) {
                    throw new BookingRefused(self::TAKEN);
                }

                $q = $draft['quote'];
                $id = Database::insert('bookings', [
                    'booking_ref'         => Booking::newReference(),
                    'customer_id'         => $customerId,
                    'created_by_staff_id' => $opts['staff_id'] ?? null,
                    'channel'             => $opts['channel'] ?? 'online',
                    'booking_type'        => $asap ? 'asap' : 'advance',
                    'service_type'        => $q['service_type'],
                    'type_code'           => $draft['cab_type'],
                    'pickup_place_id'     => $draft['pickup_place_id'],
                    'dropoff_place_id'    => $draft['dropoff_place_id'],
                    'pickup_address'      => $draft['pickup_address'],
                    'dropoff_address'     => $draft['dropoff_address'],
                    'pickup_at'           => $pickupAt->format('Y-m-d H:i:s'),
                    'duration_minutes'    => (int) $draft['duration'],
                    'passengers'          => (int) $draft['passengers'],
                    'flight_number'       => $draft['flight_number'] ?? null,
                    'flight_type'         => $draft['flight_type'] ?? null,
                    'meet_and_greet'      => !empty($draft['meet_greet']) ? 1 : 0,
                    'hire_days'           => $draft['hire_days'],
                    'daily_hire_type'     => $draft['hire_type'],
                    'planned_itinerary'   => $draft['planned_itinerary'],
                    'distance_miles'      => $draft['service'] === 'daily_hire' ? null : $draft['miles'],
                    'planned_miles'       => $draft['planned_miles'],
                    'nights_count'        => $q['nights'],
                    'notify_channel'      => $opts['notify_channel'] ?? 'sms',
                    'payment_option'      => $opts['payment_option'],
                    'payment_method'      => $opts['payment_method'] ?? null,
                    'payment_token'       => $opts['payment_token'] ?? null,
                    'status'              => 'confirmed',
                    'tariff_id'           => $draft['tariff_id'],
                    // E7: the price confirmed is exactly the price quoted.
                    'base_fare'           => Money::toDecimal($q['base_fare']),
                    'surcharges'          => Money::toDecimal($q['surcharges']),
                    'online_discount'     => Money::toDecimal($q['online_discount']),
                    'promo_discount'      => Money::toDecimal($q['promo_discount']),
                    'total_amount'        => Money::toDecimal($q['total']),
                    'created_at'          => $now->format('Y-m-d H:i:s'),
                ]);

                // Daily hire: one leg per hire day (C8).
                if ($draft['service'] === 'daily_hire') {
                    $days = max(1, (int) $draft['hire_days']);
                    for ($i = 0; $i < $days; $i++) {
                        Database::insert('booking_legs', [
                            'booking_id' => $id,
                            'day_number' => $i + 1,
                            'leg_date'   => $pickupAt->modify("+$i day")->format('Y-m-d'),
                        ]);
                    }
                }

                // F1: take the payment only after the second availability check.
                if (isset($opts['charge'])) {
                    $error = ($opts['charge'])($id, $q['total']);
                    if ($error) {
                        throw new BookingRefused($error);
                    }
                }
                return $id;
            });
        } catch (BookingRefused $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        if (!$outer) {
            Events::dispatch('booking.confirmed', $result);
        }
        $ref = Database::value('SELECT booking_ref FROM bookings WHERE booking_id = ?', [$result]);
        return ['ok' => true, 'message' => 'Booking confirmed.', 'booking_id' => $result, 'booking_ref' => $ref];
    }
}
