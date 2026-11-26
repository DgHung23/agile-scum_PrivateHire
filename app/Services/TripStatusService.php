<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Events;
use App\Core\Money;
use App\Models\Booking;
use App\Models\Tariff;
use DateTimeImmutable;

/**
 * US-33 Update Trip Status (H4, H6, H7, H9, E4, F7).
 * Driver Assigned → En Route → Arrived → Passenger On Board → Completed, in that order only.
 * A Daily hire moves through the same steps once per hire day (one leg per day, H4).
 */
final class TripStatusService
{
    public const START_WINDOW_MINUTES = 60;
    public const EXTRA_WAIT_MINUTES = 30;

    private const NEXT = [
        'driver_assigned' => 'en_route',
        'en_route'        => 'arrived',
        'arrived'         => 'on_board',
        'on_board'        => 'completed',
    ];

    public const ACTION_LABELS = [
        'en_route'  => 'Start journey',
        'arrived'   => 'Arrived',
        'on_board'  => 'Passenger on board',
        'completed' => 'Complete trip',
    ];

    /** The step the driver may take next, or null with the reason. @return array{0:?string,1:string} */
    public static function nextStep(array $b, DateTimeImmutable $now): array
    {
        $next = self::NEXT[$b['status']] ?? null;
        if ($next === null) {
            return [null, ''];
        }
        if ($next === 'en_route' && $b['booking_type'] !== 'asap') {
            // H9: start at most 60 minutes before pickup (an ASAP trip starts at once).
            $start = self::legStart($b);
            $earliest = $start->modify('-' . self::START_WINDOW_MINUTES . ' minutes');
            if ($now < $earliest) {
                return [null, 'You can start this journey from ' . $earliest->format('D j M H:i') . ' (60 minutes before pickup).'];
            }
        }
        return [$next, ''];
    }

    /**
     * Move the trip to the next status. Daily hire needs the day's actual miles when it is
     * completed.
     *
     * @return array{ok:bool, message:string}
     */
    public function advance(int $bookingId, int $driverId, string $to, array $input = []): array
    {
        $now = Clock::now();
        $b = Booking::find($bookingId);
        if (!$b || (int) $b['driver_id'] !== $driverId) {
            return ['ok' => false, 'message' => 'This is not your trip.'];
        }
        [$next, $why] = self::nextStep($b, $now);
        if ($next !== $to) {
            return ['ok' => false, 'message' => $why ?: 'That step is not allowed now. Trips move in order: Start journey, Arrived, Passenger on board, Complete.'];
        }
        $leg = $b['service_type'] === 'daily_hire' ? self::currentLeg($bookingId) : null;
        $sqlNow = $now->format('Y-m-d H:i:s');
        $message = Booking::STATUS_LABELS[$to] . '.';

        Database::transaction(function () use ($b, $leg, $to, $sqlNow, $now, $input, &$message) {
            $update = ['status' => $to];
            $legUpdate = [];
            switch ($to) {
                case 'en_route':
                    $update['en_route_at'] = $sqlNow;
                    $update['estimated_arrival_at'] = max($now->modify('+10 minutes'), self::legStart($b))->format('Y-m-d H:i:s');
                    $legUpdate = ['status' => 'en_route', 'en_route_at' => $sqlNow];
                    break;
                case 'arrived':
                    $update['arrived_at'] = $sqlNow;
                    $legUpdate = ['arrived_at' => $sqlNow];
                    break;
                case 'on_board':
                    $update['boarded_at'] = $sqlNow;
                    $legUpdate = ['status' => 'on_board', 'boarded_at' => $sqlNow];
                    if ($b['service_type'] !== 'daily_hire') {
                        $fee = self::waitingFee($b + ['arrived_at' => $b['arrived_at']], $now);
                        if ($fee['amount'] > 0) {
                            Database::insert('booking_fees', [
                                'booking_id' => $b['booking_id'], 'fee_type' => 'waiting',
                                'amount' => Money::toDecimal($fee['amount']), 'quantity' => $fee['blocks'], 'created_at' => $sqlNow,
                            ]);
                            $message .= sprintf(' Waiting fee %s (%d × 15 min).', money($fee['amount']), $fee['blocks']);
                        }
                    }
                    break;
                case 'completed':
                    $update['completed_at'] = $sqlNow;
                    if ($leg) {
                        $miles = (float) ($input['actual_miles'] ?? -1);
                        $legStart = new DateTimeImmutable($leg['leg_date'] . ' ' . substr($b['pickup_at'], 11));
                        $plannedEnd = $legStart->modify('+' . (int) $b['duration_minutes'] . ' minutes');
                        $overtime = $now > $plannedEnd ? (int) ceil(($now->getTimestamp() - $plannedEnd->getTimestamp()) / 3600) : 0;
                        $legUpdate = ['status' => 'completed', 'completed_at' => $sqlNow, 'actual_miles' => $miles, 'overtime_hours' => $overtime];
                    }
                    break;
            }
            if ($leg) {
                Database::update('booking_legs', $legUpdate, 'leg_id = ?', [$leg['leg_id']]);
                if ($to === 'completed' && self::currentLeg((int) $b['booking_id'])) {
                    // More hire days to come: the booking waits for the next day's start.
                    $update = ['status' => 'driver_assigned', 'en_route_at' => null, 'arrived_at' => null, 'boarded_at' => null];
                    $message = 'Day ' . $leg['day_number'] . ' completed.';
                }
            }
            Database::update('bookings', $update, 'booking_id = ?', [$b['booking_id']]);
            Audit::log('trip_' . $to, 'booking', (int) $b['booking_id'], null, ['booking_ref' => $b['booking_ref'], 'leg' => $leg['day_number'] ?? null], null);
        });

        $b = Booking::find($bookingId);
        if ($b['status'] === 'completed') {
            $message .= ' ' . $this->closeTrip($b);
        }
        Events::dispatch('trip.status_changed', $bookingId, $b['status']);
        return ['ok' => true, 'message' => trim($message)];
    }

    /**
     * H6 + H7: free waiting, then £10 for each started 15 minutes until Passenger On Board,
     * at most 30 extra minutes (60 when Control Centre extended the wait, H8). Never discounted.
     *
     * @return array{amount:int, blocks:int, free_until:?DateTimeImmutable}
     */
    public static function waitingFee(array $b, DateTimeImmutable $boardedAt): array
    {
        if ($b['service_type'] === 'daily_hire' || empty($b['arrived_at'])) {
            return ['amount' => 0, 'blocks' => 0, 'free_until' => null];
        }
        $freeUntil = self::freeWaitingEnds($b);
        $late = ($boardedAt->getTimestamp() - $freeUntil->getTimestamp()) / 60;
        if ($late <= 0) {
            return ['amount' => 0, 'blocks' => 0, 'free_until' => $freeUntil];
        }
        $maxBlocks = (self::EXTRA_WAIT_MINUTES * ($b['extra_wait_extended'] ? 2 : 1)) / 15;
        $blocks = min((int) ceil($late / 15), (int) $maxBlocks);
        $rate = Tariff::find((int) $b['tariff_id'])['waiting_fee_15m'];
        return ['amount' => $blocks * $rate, 'blocks' => $blocks, 'free_until' => $freeUntil];
    }

    /**
     * H6: international airport 30 minutes and domestic 15 minutes from the real landing time;
     * elsewhere 15 minutes from the booked time or Arrived, whichever is later (ASAP: Arrived).
     */
    public static function freeWaitingEnds(array $b): DateTimeImmutable
    {
        if ($b['flight_number']) {
            $landed = new DateTimeImmutable($b['actual_landing_at'] ?? $b['pickup_at']);
            return $landed->modify('+' . ($b['flight_type'] === 'international' ? 30 : 15) . ' minutes');
        }
        $arrived = new DateTimeImmutable($b['arrived_at']);
        $from = $b['booking_type'] === 'asap' ? $arrived : max($arrived, new DateTimeImmutable($b['pickup_at']));
        return $from->modify('+15 minutes');
    }

    /** When the extra waiting time (30 minutes after free waiting) ends (H8). */
    public static function extraWaitingEnds(array $b): ?DateTimeImmutable
    {
        if ($b['service_type'] === 'daily_hire' || empty($b['arrived_at'])) {
            return null;
        }
        return self::freeWaitingEnds($b)->modify('+' . (self::EXTRA_WAIT_MINUTES * ($b['extra_wait_extended'] ? 2 : 1)) . ' minutes');
    }

    /**
     * Completed closes the trip: Daily hire extras are added (E4) and later charges on a
     * prepaid booking are taken with the stored token (F7). Pay-the-driver amounts are
     * collected by the driver (US-22).
     */
    private function closeTrip(array $b): string
    {
        $msg = '';
        if ($b['service_type'] === 'daily_hire') {
            $legs = Database::all("SELECT * FROM booking_legs WHERE booking_id = ? AND status = 'completed'", [$b['booking_id']]);
            $actual = array_sum(array_map(fn ($l) => (float) $l['actual_miles'], $legs));
            $overtime = array_sum(array_map(fn ($l) => (int) $l['overtime_hours'], $legs));
            $calc = new FareCalculator(Tariff::find((int) $b['tariff_id']));
            $x = $calc->dailyHireExtras((float) $b['hire_days'], (float) $b['planned_miles'], $actual, $overtime, $b['type_code']);
            Database::update('bookings', ['actual_miles' => $actual, 'overtime_hours' => $overtime], 'booking_id = ?', [$b['booking_id']]);
            $now = Clock::sql();
            if ($x['extra_miles_amount'] > 0) {
                Database::insert('booking_fees', ['booking_id' => $b['booking_id'], 'fee_type' => 'extra_miles', 'amount' => Money::toDecimal($x['extra_miles_amount']), 'quantity' => $x['extra_miles'], 'created_at' => $now]);
                $msg .= sprintf('Extra miles %s. ', money($x['extra_miles_amount']));
            }
            if ($x['overtime_amount'] > 0) {
                Database::insert('booking_fees', ['booking_id' => $b['booking_id'], 'fee_type' => 'overtime', 'amount' => Money::toDecimal($x['overtime_amount']), 'quantity' => $overtime, 'created_at' => $now]);
                $msg .= sprintf('Overtime %d h %s. ', $overtime, money($x['overtime_amount']));
            }
        }
        $later = self::laterCharges((int) $b['booking_id']);
        if ($later > 0 && $b['payment_option'] === 'prepay') {
            $r = CardPayment::chargeLater($b, $later, 'later charges');
            $msg .= $r['ok'] ? sprintf('%s charged to the saved card.', money($later)) : $r['message'];
        } elseif ($b['payment_option'] === 'pay_driver') {
            $msg .= sprintf('Collect %s from the customer.', money(self::amountDue($b)));
        }
        return trim($msg);
    }

    /** Waiting, overtime and extra-miles fees of the booking, in pence (never discounted, E6). */
    public static function laterCharges(int $bookingId): int
    {
        return Money::toPence(Database::value(
            "SELECT COALESCE(SUM(amount), 0) FROM booking_fees WHERE booking_id = ? AND fee_type IN ('waiting', 'overtime', 'extra_miles')",
            [$bookingId]
        ));
    }

    /** What a pay-the-driver customer owes the driver: fare + later charges (F7, F8). */
    public static function amountDue(array $b): int
    {
        if ($b['payment_option'] === 'prepay') {
            return DriverCollection::prepaidShortfall($b);
        }
        $due = Money::toPence($b['total_amount']) + self::laterCharges((int) $b['booking_id']);
        if ($b['service_type'] === 'daily_hire') {
            // I13: hire days cancelled in advance are not collected.
            $cancelledDays = (int) Database::value("SELECT COUNT(*) FROM booking_legs WHERE booking_id = ? AND status = 'cancelled' AND completed_at IS NULL AND cancelled_at IS NOT NULL", [$b['booking_id']]);
            $due -= $cancelledDays * NoShowService::dayPrice($b);
        }
        return $due;
    }

    /** Start time of the trip, or of today's hire day for Daily hire. */
    public static function legStart(array $b): DateTimeImmutable
    {
        if ($b['service_type'] === 'daily_hire' && ($leg = self::currentLeg((int) $b['booking_id']))) {
            return new DateTimeImmutable($leg['leg_date'] . ' ' . substr($b['pickup_at'], 11));
        }
        return new DateTimeImmutable($b['pickup_at']);
    }

    /** The first hire day that is not finished. */
    public static function currentLeg(int $bookingId): ?array
    {
        return Database::one(
            "SELECT * FROM booking_legs WHERE booking_id = ? AND status IN ('scheduled', 'en_route', 'on_board') ORDER BY day_number LIMIT 1",
            [$bookingId]
        );
    }
}
