<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\CardGateway;
use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Models\Booking;
use DateTimeImmutable;

/**
 * US-31 Record No-show (H8, I8, I13, F9).
 * A transfer: when the extra waiting time has ended and the passenger is not on board,
 * Control Centre calls the customer; if they cannot be reached or are not coming, a No-show is
 * recorded. If they are on the way, the driver waits up to 30 more minutes (once).
 * A Daily hire day: 60 minutes after the day's start time.
 */
final class NoShowService
{
    public const DAILY_HIRE_MINUTES = 60;

    /** When Control Centre may act, or null if not yet / not applicable. */
    public static function availableFrom(array $b): ?DateTimeImmutable
    {
        if ($b['service_type'] === 'daily_hire') {
            $leg = TripStatusService::currentLeg((int) $b['booking_id']);
            if (!$leg || $leg['status'] === 'on_board' || !in_array($b['status'], ['driver_assigned', 'en_route', 'arrived'], true)) {
                return null;
            }
            return TripStatusService::legStart($b)->modify('+' . self::DAILY_HIRE_MINUTES . ' minutes');
        }
        if ($b['status'] !== 'arrived') {
            return null;
        }
        return TripStatusService::extraWaitingEnds($b);
    }

    public static function canRecord(array $b, DateTimeImmutable $now): bool
    {
        $from = self::availableFrom($b);
        return $from !== null && $now >= $from;
    }

    /** H8: the customer is on the way: the driver waits up to 30 more minutes, once. */
    public function extendWait(int $bookingId, ?int $staffId): array
    {
        $b = Booking::find($bookingId);
        if (!$b || $b['service_type'] === 'daily_hire' || !self::canRecord($b, Clock::now()) || $b['extra_wait_extended']) {
            return ['ok' => false, 'message' => 'The wait cannot be extended now.'];
        }
        Database::update('bookings', ['extra_wait_extended' => 1], 'booking_id = ?', [$bookingId]);
        Audit::log('wait_extended', 'booking', $bookingId, 'Customer on the way (H8)', [], $staffId);
        $b = Booking::find($bookingId);
        return ['ok' => true, 'message' => sprintf('%s: the driver waits until %s; the waiting fee continues.', $b['booking_ref'], TripStatusService::extraWaitingEnds($b)->format('H:i'))];
    }

    /** @return array{ok:bool, message:string} */
    public function record(int $bookingId, ?int $staffId, string $reason): array
    {
        $now = Clock::now();
        $b = Booking::find($bookingId);
        if (!$b || !self::canRecord($b, $now)) {
            return ['ok' => false, 'message' => 'A No-show can only be recorded after the waiting time has ended and the passenger is not on board (H8, I13).'];
        }
        $sqlNow = $now->format('Y-m-d H:i:s');

        $message = Database::transaction(function () use ($b, $staffId, $reason, $sqlNow) {
            $total = Money::toPence($b['total_amount']);
            $owed = $total;
            $refund = 0;
            $finished = true;
            $msg = $b['booking_ref'] . ': No-show recorded.';

            if ($b['service_type'] === 'daily_hire') {
                $leg = TripStatusService::currentLeg((int) $b['booking_id']);
                Database::update('booking_legs', ['status' => 'no_show'], 'leg_id = ?', [$leg['leg_id']]);
                $owed = self::dayPrice($b);
                if ($b['daily_hire_type'] === 'away' && (int) $leg['day_number'] === 1) {
                    // I13: a No-show on the first day of a trip away cancels the whole trip;
                    // the other days and the overnight allowance are refunded.
                    Database::query("UPDATE booking_legs SET status = 'cancelled', cancelled_at = ? WHERE booking_id = ? AND status = 'scheduled'", [$sqlNow, $b['booking_id']]);
                    $refund = $total - $owed;
                    $msg .= ' The whole trip away is cancelled; the other days and the overnight allowance are not charged.';
                } else {
                    $finished = TripStatusService::currentLeg((int) $b['booking_id']) === null;
                    $msg .= sprintf(' Day %d is charged in full (%s).', $leg['day_number'], money($owed));
                }
            }

            if ($finished) {
                $finalStatus = 'no_show';
                if ($b['service_type'] === 'daily_hire' && Database::value("SELECT 1 FROM booking_legs WHERE booking_id = ? AND status = 'completed'", [$b['booking_id']])) {
                    $finalStatus = 'completed';
                }
                Database::update('bookings', ['status' => $finalStatus, 'no_show_at' => $sqlNow], 'booking_id = ?', [$b['booking_id']]);
            } else {
                Database::update('bookings', ['status' => 'driver_assigned', 'en_route_at' => null, 'arrived_at' => null], 'booking_id = ?', [$b['booking_id']]);
            }

            // I8: no waiting fee on a No-show.
            Database::query("DELETE FROM booking_fees WHERE booking_id = ? AND fee_type = 'waiting'", [$b['booking_id']]);

            if ($b['payment_option'] === 'pay_driver') {
                // F9: the fare becomes an outstanding balance (US-65).
                BalanceService::record((int) $b['customer_id'], (int) $b['booking_id'], 'no_show', $owed, $staffId);
                $msg .= sprintf(' %s is recorded as an outstanding balance.', money($owed));
            } elseif ($refund > 0) {
                // F6: refunded to the card that paid.
                $charge = Database::one("SELECT * FROM payments WHERE booking_id = ? AND purpose = 'fare' AND status = 'succeeded' ORDER BY payment_id LIMIT 1", [$b['booking_id']]);
                $r = CardGateway::refund((string) ($charge['provider_ref'] ?? ''), $refund);
                CardPayment::recordPayment((int) $b['booking_id'], $charge['card_id'] ?? null, 'refund', $refund, 'succeeded', $r['ref'], 'refund');
                $msg .= sprintf(' %s refunded to the card.', money($refund));
            } else {
                $msg .= ' Prepaid fare kept, no refund (I8).';
            }

            Audit::log('no_show', 'booking', (int) $b['booking_id'], $reason, ['owed' => Money::toDecimal($owed), 'refund' => Money::toDecimal($refund)], $staffId);
            return $msg;
        });
        return ['ok' => true, 'message' => $message];
    }

    /** One hire day's share of the price (I13): the days' price split evenly, without the overnight allowance. */
    public static function dayPrice(array $b): int
    {
        $total = Money::toPence($b['total_amount']);
        $base = Money::toPence($b['base_fare']);
        $surcharges = Money::toPence($b['surcharges']);
        $days = max(1, (int) $b['hire_days']);
        if ($base + $surcharges === 0) {
            return 0;
        }
        return Money::divRound($total * $base, ($base + $surcharges) * $days);
    }
}
