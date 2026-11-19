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
 * US-35 Cancel Booking and US-36 Cancel ASAP Booking (I1 to I6, I12, I13, F6, F7, F9). Works out what a cancellation costs
 * now and carries it out: refund to the method used to pay, a £5 fee taken from the refund or
 * recorded as an outstanding balance, and one late cancellation counted where the rules say so.
 */
final class CancellationService
{
    public const FEE = 500;            // I3, I5: £5
    public const GRACE_MINUTES = 5;    // I12
    public const LATE_DRIVER = 10;     // I6

    /**
     * What cancelling costs at $now. For a Daily hire in London pass the hire day ($leg).
     *
     * @return array{allowed:bool, fee:int, late:bool, codeLost:bool, band:string, message:string}
     */
    public static function terms(array $b, DateTimeImmutable $now, ?array $leg = null): array
    {
        if (!in_array($b['status'], ['confirmed', 'driver_assigned', 'en_route'], true)) {
            return self::refuse(in_array($b['status'], ['arrived', 'on_board'], true)
                ? 'The driver has arrived, so the booking can no longer be cancelled; the waiting and No-show rules apply.'
                : 'This booking can no longer be cancelled.');
        }
        if (self::driverLate($b, $now)) {
            return self::make(0, false, 'Driver more than 10 minutes late', 'Free: the driver is more than 10 minutes late. Full refund, code kept, not counted as a late cancellation (I6).');
        }
        if ($b['booking_type'] === 'asap') {
            return self::asapTerms($b, $now);
        }
        if ($b['service_type'] === 'daily_hire') {
            return self::dailyHireTerms($b, $now, $leg);
        }
        if ($b['status'] === 'en_route') {
            return self::refuse('The driver is on the way, so the booking can no longer be cancelled (I4).');
        }
        return self::bandTerms($b, new DateTimeImmutable($b['pickup_at']), $now);
    }

    /** The time bands shown before a booking is confirmed and on the cancel page (US-35). */
    public static function bands(): array
    {
        return [
            ['when' => 'Within 5 minutes of booking', 'cost' => 'Free, full refund, code kept'],
            ['when' => 'More than 24 hours before pickup', 'cost' => 'Free, full refund, code kept'],
            ['when' => '24 hours to 60 minutes before pickup', 'cost' => 'Full refund, promo code lost, counts as a late cancellation'],
            ['when' => 'Within 60 minutes of pickup', 'cost' => '£5 fee, promo code lost, counts as a late cancellation'],
            ['when' => 'Once the driver is on the way', 'cost' => 'Cannot be cancelled, unless the driver is more than 10 minutes late (then free)'],
        ];
    }

    /** US-36, I5: ASAP bookings can be cancelled until the driver arrives. */
    private static function asapTerms(array $b, DateTimeImmutable $now): array
    {
        if ($b['status'] === 'confirmed' || !$b['driver_assigned_at']) {
            return self::make(0, false, 'Before a driver is assigned', 'Free: no driver has been assigned yet. Full refund, code kept (I5).');
        }
        $sinceAssigned = ($now->getTimestamp() - strtotime($b['driver_assigned_at'])) / 60;
        if ($sinceAssigned <= self::GRACE_MINUTES) {
            return self::make(0, false, 'Within 5 minutes of the driver being assigned', 'Free: the driver was assigned less than 5 minutes ago. Full refund, code kept (I5).');
        }
        return self::make(self::FEE, true, 'After that, until the driver arrives', 'A £5 fee applies and this counts as a late cancellation' . ((float) $b['promo_discount'] > 0 ? '; the promo code used is lost' : '') . ' (I5).');
    }

    /** The ASAP time bands (US-36). */
    public static function asapBands(): array
    {
        return [
            ['when' => 'Before a driver is assigned', 'cost' => 'Free, full refund, code kept'],
            ['when' => 'Within 5 minutes of the driver being assigned', 'cost' => 'Free, full refund, code kept'],
            ['when' => 'After that, until the driver arrives', 'cost' => '£5 fee, promo code lost, counts as a late cancellation'],
            ['when' => 'Once the driver has arrived', 'cost' => 'Cannot be cancelled; waiting and No-show rules apply'],
            ['when' => 'Driver more than 10 minutes late against the estimated time', 'cost' => 'Free, full refund, code kept'],
        ];
    }

    /** I1 to I3 and I12, measured from the start of the trip or of the hire day. */
    private static function bandTerms(array $b, DateTimeImmutable $start, DateTimeImmutable $now): array
    {
        $sinceBooked = ($now->getTimestamp() - strtotime($b['created_at'])) / 60;
        if ($sinceBooked <= self::GRACE_MINUTES) {
            return self::make(0, false, 'Within 5 minutes of booking', 'Free: cancelled within 5 minutes of booking. Full refund, code kept (I12).');
        }
        $minutes = ($start->getTimestamp() - $now->getTimestamp()) / 60;
        if ($minutes > 24 * 60) {
            return self::make(0, false, 'More than 24 hours before pickup', 'Free: more than 24 hours before pickup. Full refund, code kept (I1).');
        }
        if ($minutes >= 60) {
            return self::make(0, true, '24 hours to 60 minutes before pickup', 'Full refund, but this counts as a late cancellation' . ((float) $b['promo_discount'] > 0 ? ' and the promo code used is lost' : '') . ' (I2).');
        }
        return self::make(self::FEE, true, 'Within 60 minutes of pickup', 'A £5 fee applies and this counts as a late cancellation' . ((float) $b['promo_discount'] > 0 ? '; the promo code used is lost' : '') . ' (I3).');
    }

    /** I13: London hire is cancelled day by day; a trip away only as a whole before day 1 starts. */
    private static function dailyHireTerms(array $b, DateTimeImmutable $now, ?array $leg): array
    {
        if ($b['daily_hire_type'] === 'away') {
            if ($leg !== null || $b['status'] === 'en_route') {
                return self::refuse('A trip away can only be cancelled as a whole, before the driver sets off on the first day (I13).');
            }
            return self::bandTerms($b, new DateTimeImmutable($b['pickup_at']), $now);
        }
        if ($leg === null) {
            return self::refuse('Choose the hire day to cancel: a Daily hire in London is cancelled day by day (I13).');
        }
        if ($leg['status'] !== 'scheduled' || ((int) $leg['day_number'] === self::currentDay($b) && $b['status'] === 'en_route')) {
            return self::refuse('Day ' . $leg['day_number'] . ' has started and can no longer be cancelled.');
        }
        return self::bandTerms($b, new DateTimeImmutable($leg['leg_date'] . ' ' . substr($b['pickup_at'], 11)), $now);
    }

    /** I6: the driver is more than 10 minutes late against the booked (or estimated) time. */
    public static function driverLate(array $b, DateTimeImmutable $now): bool
    {
        if (!in_array($b['status'], ['confirmed', 'driver_assigned', 'en_route'], true)) {
            return false;
        }
        $due = $b['booking_type'] === 'asap' && $b['estimated_arrival_at'] ? $b['estimated_arrival_at'] : $b['pickup_at'];
        if ($b['service_type'] === 'daily_hire') {
            $due = TripStatusService::legStart($b)->format('Y-m-d H:i:s');
        }
        return $now->getTimestamp() > strtotime($due) + self::LATE_DRIVER * 60;
    }

    /**
     * Cancel the booking (or one London hire day) now.
     *
     * @param 'customer'|'staff' $by
     * @return array{ok:bool, message:string}
     */
    public function cancel(int $bookingId, string $by, ?int $staffId = null, ?string $reason = null, ?int $legId = null): array
    {
        $now = Clock::now();
        return Database::transaction(function () use ($bookingId, $by, $staffId, $reason, $legId, $now) {
            $b = Database::one('SELECT * FROM bookings WHERE booking_id = ? FOR UPDATE', [$bookingId]);
            $leg = $legId ? Database::one('SELECT * FROM booking_legs WHERE leg_id = ? AND booking_id = ?', [$legId, $bookingId]) : null;
            if (!$b || ($legId && !$leg)) {
                return ['ok' => false, 'message' => 'Booking not found.'];
            }
            $t = self::terms($b, $now, $leg);
            if (!$t['allowed']) {
                return ['ok' => false, 'message' => $t['message']];
            }
            $sqlNow = $now->format('Y-m-d H:i:s');
            $price = $leg ? NoShowService::dayPrice($b) : Money::toPence($b['total_amount']);
            $fee = min($t['fee'], $price);
            $msg = $b['booking_ref'] . ($leg ? ' day ' . $leg['day_number'] : '') . ' cancelled.';

            if ($leg) {
                Database::update('booking_legs', ['status' => 'cancelled', 'cancelled_at' => $sqlNow], 'leg_id = ?', [$leg['leg_id']]);
            } else {
                Database::query("UPDATE booking_legs SET status = 'cancelled', cancelled_at = ? WHERE booking_id = ? AND status = 'scheduled'", [$sqlNow, $bookingId]);
            }
            $remaining = (int) Database::value("SELECT COUNT(*) FROM booking_legs WHERE booking_id = ? AND status <> 'cancelled'", [$bookingId]);
            $whole = !$leg || $remaining === 0;
            $update = ['is_late_cancel' => $t['late'] || $b['is_late_cancel'] ? 1 : 0];
            if ($whole) {
                $update += [
                    'status' => 'cancelled', 'cancelled_at' => $sqlNow, 'cancelled_by' => $by,
                    'cancelled_by_staff_id' => $staffId, 'cancel_reason' => $reason,
                ];
            }
            Database::update('bookings', $update, 'booking_id = ?', [$bookingId]);

            if ($fee > 0) {
                Database::insert('booking_fees', [
                    'booking_id' => $bookingId, 'leg_id' => $leg['leg_id'] ?? null, 'fee_type' => 'cancel',
                    'amount' => Money::toDecimal($fee), 'created_at' => $sqlNow,
                ]);
            }

            if ($b['payment_option'] === 'prepay') {
                // F6, F7: refund to the method used, less the fee.
                $refund = min($price - $fee, self::paid($bookingId));
                if ($refund > 0) {
                    $charge = Database::one("SELECT * FROM payments WHERE booking_id = ? AND purpose = 'fare' AND status = 'succeeded' ORDER BY payment_id LIMIT 1", [$bookingId]);
                    $r = CardGateway::refund((string) ($charge['provider_ref'] ?? ''), $refund);
                    CardPayment::recordPayment($bookingId, isset($charge['card_id']) ? (int) $charge['card_id'] : null, 'refund', $refund, 'succeeded', $r['ref'] ?? null, 'refund');
                    $msg .= sprintf(' %s refunded to the card used to pay.', money($refund));
                }
                if ($fee > 0) {
                    $msg .= sprintf(' A %s fee was kept.', money($fee));
                }
            } elseif ($fee > 0) {
                // F7, F9: pay the driver – the fee becomes an outstanding balance (US-65).
                BalanceService::record((int) $b['customer_id'], $bookingId, 'cancel_fee', $fee, $staffId);
                $msg .= sprintf(' The %s fee is recorded as an outstanding balance.', money($fee));
            }
            if ($t['late']) {
                $msg .= ' This counts as a late cancellation.';
            }

            Audit::log($leg ? 'hire_day_cancelled' : 'booking_cancelled', 'booking', $bookingId, $reason, [
                'by' => $by, 'band' => $t['band'], 'fee' => Money::toDecimal($fee), 'late' => $t['late'], 'day' => $leg['day_number'] ?? null,
            ], $staffId);
            Notifier::cancelled($bookingId, $msg);
            return ['ok' => true, 'message' => $msg];
        });
    }

    /** Fare paid by card, less refunds already made. */
    private static function paid(int $bookingId): int
    {
        $in = Money::toPence((string) Database::value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE booking_id = ? AND purpose = 'fare' AND direction = 'in' AND status = 'succeeded'", [$bookingId]));
        $out = Money::toPence((string) Database::value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE booking_id = ? AND direction = 'refund' AND status = 'succeeded'", [$bookingId]));
        return max(0, $in - $out);
    }

    private static function currentDay(array $b): int
    {
        $leg = TripStatusService::currentLeg((int) $b['booking_id']);
        return $leg ? (int) $leg['day_number'] : 0;
    }

    private static function make(int $fee, bool $late, string $band, string $message): array
    {
        return ['allowed' => true, 'fee' => $fee, 'late' => $late, 'codeLost' => $late, 'band' => $band, 'message' => $message];
    }

    private static function refuse(string $message): array
    {
        return ['allowed' => false, 'fee' => 0, 'late' => false, 'codeLost' => false, 'band' => '', 'message' => $message];
    }
}
