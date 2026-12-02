<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\CardGateway;
use App\Adapters\RouteService;
use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Models\Booking;
use App\Models\Tariff;
use DateTimeImmutable;

/**
 * US-37 Amend Booking (I7, I4, E9, F8) and US-38 Amend Booking for Customer (I10).
 *
 * Amending changes the same booking and keeps its reference. Before the driver is En Route any
 * detail can change, except that within 24 hours of pickup the date and time cannot be moved.
 * Once the driver is En Route only the destination or an extra stop can change; changing the
 * pickup shows "Please call us". The price is worked out again with the tariff that applied when
 * the booking was made and the difference is settled at once: a higher price is charged, a lower
 * one refunded, and for pay the driver the amount due is updated. If the extra charge fails the
 * change is not saved; if the driver is already on the way the driver collects the difference.
 */
final class AmendmentService
{
    public const LOCK_HOURS = 24;
    public const CALL_US = 'Please call us to change the pickup. The Call Centre will pass the request to Control Centre.';

    /** @return array{allowed:bool, stage:string, time_locked:bool, message:string} */
    public static function terms(array $b, DateTimeImmutable $now): array
    {
        $started = (int) Database::value("SELECT COUNT(*) FROM booking_legs WHERE booking_id = ? AND status <> 'scheduled'", [$b['booking_id']]) > 0;
        if (in_array($b['status'], ['confirmed', 'driver_assigned'], true) && !$started) {
            $locked = $b['booking_type'] === 'asap' || strtotime($b['pickup_at']) - $now->getTimestamp() < self::LOCK_HOURS * 3600;
            return ['allowed' => true, 'stage' => 'before', 'time_locked' => $locked, 'message' => $locked
                ? 'The pickup is within 24 hours, so the date and time cannot be moved. Everything else can still change. To move the time, cancel under the cancellation rules and book again.'
                : 'You can change any detail of this booking.'];
        }
        if (in_array($b['status'], ['confirmed', 'driver_assigned', 'en_route', 'arrived', 'on_board'], true)) {
            return ['allowed' => true, 'stage' => 'on_the_way', 'time_locked' => true,
                'message' => 'The driver is already on the way, so only the destination or an extra stop can change. For anything else please call us.'];
        }
        return ['allowed' => false, 'stage' => 'closed', 'time_locked' => true, 'message' => 'This booking can no longer be changed.'];
    }

    /** The journey form values of a booking, used to refill the amend form (and as the locked values). */
    public static function inputFor(array $b): array
    {
        $in = [
            'service'         => in_array($b['service_type'], ['local', 'long_distance'], true) ? 'standard' : $b['service_type'],
            'when'            => $b['booking_type'] === 'asap' ? 'asap' : 'advance',
            'date'            => substr($b['pickup_at'], 0, 10),
            'time'            => substr($b['pickup_at'], 11, 5),
            'passengers'      => (int) $b['passengers'],
            'cab_type'        => $b['type_code'],
            'pickup_place_id' => $b['pickup_place_id'],
            'dropoff_place_id' => $b['dropoff_place_id'],
            'via_place_id'    => $b['via_place_id'],
            'flight_number'   => $b['flight_number'],
            'meet_greet'      => (bool) $b['meet_and_greet'],
        ];
        if ($b['service_type'] === 'daily_hire') {
            $ids = [];
            foreach (RouteService::places() as $p) {
                $ids[$p['name']] = (int) $p['place_id'];
            }
            $names = array_map('trim', explode('→', preg_replace('/\s*\(each day\)$/', '', (string) $b['planned_itinerary'])));
            $route = array_values(array_filter(array_map(fn ($n) => $ids[$n] ?? null, $names)));
            $return = count($route) > 1 && end($route) === $route[0];
            if ($return) {
                array_pop($route);
            }
            $in['hire_days'] = rtrim(rtrim((string) $b['hire_days'], '0'), '.');
            $in['hire_type'] = $b['daily_hire_type'];
            $in['stops'] = array_slice($route, 1);
            $in['return_to_start'] = $return;
        }
        return $in;
    }

    /**
     * Check a requested change and price it, without saving anything.
     *
     * @return array{ok:bool, errors:array<string,string>, terms:array, draft?:array, old_total?:int, new_total?:int, difference?:int, alternatives?:?array}
     */
    public static function preview(array $b, array $in, DateTimeImmutable $now): array
    {
        $terms = self::terms($b, $now);
        if (!$terms['allowed']) {
            return ['ok' => false, 'errors' => ['general' => $terms['message']], 'terms' => $terms];
        }
        $orig = self::inputFor($b);
        $errors = [];
        $merged = $orig;

        if ($terms['stage'] === 'before') {
            $editable = ['service', 'pickup_place_id', 'dropoff_place_id', 'via_place_id', 'passengers', 'cab_type', 'flight_number', 'hire_days', 'hire_type', 'stops'];
            if (!$terms['time_locked']) {
                $editable = array_merge($editable, ['when', 'date', 'time']);
            }
            foreach ($editable as $k) {
                if (array_key_exists($k, $in)) {
                    $merged[$k] = $in[$k];
                }
            }
            $merged['meet_greet'] = !empty($in['meet_greet']);
            if ($b['service_type'] === 'daily_hire' || ($merged['service'] ?? '') === 'daily_hire') {
                $merged['return_to_start'] = !empty($in['return_to_start']);
            }
            if ($terms['time_locked']) {
                foreach (['when', 'date', 'time'] as $k) {
                    if (isset($in[$k]) && (string) $in[$k] !== (string) $orig[$k]) {
                        $errors['date'] = 'The date and time cannot be moved within 24 hours of pickup. To move them, cancel under the cancellation rules and book again (I7).';
                    }
                }
            }
        } else {
            // I4: En Route - only the destination or an extra stop.
            foreach (['dropoff_place_id', 'via_place_id', 'stops'] as $k) {
                if (array_key_exists($k, $in)) {
                    $merged[$k] = $in[$k];
                }
            }
            $merged['return_to_start'] = $b['service_type'] === 'daily_hire' ? !empty($in['return_to_start']) : false;
            foreach (['pickup_place_id', 'service', 'cab_type', 'passengers', 'when', 'date', 'time', 'hire_days', 'hire_type', 'flight_number'] as $k) {
                if (isset($in[$k]) && (string) $in[$k] !== (string) ($orig[$k] ?? '')) {
                    $errors[$k === 'pickup_place_id' ? 'pickup_place_id' : $k] = $k === 'pickup_place_id' ? self::CALL_US : 'Please call us to change this once the driver is on the way.';
                }
            }
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'terms' => $terms];
        }

        $unchangedTime = $terms['time_locked'] || ((string) $merged['date'] === $orig['date'] && (string) $merged['time'] === $orig['time'] && $merged['when'] === $orig['when']);
        $r = (new QuoteService())->build($merged, $b['channel'] === 'online', $now, Tariff::find((int) $b['tariff_id']), (int) $b['booking_id'], $unchangedTime ? $b['pickup_at'] : null);
        if ($r['errors']) {
            return ['ok' => false, 'errors' => $r['errors'], 'terms' => $terms];
        }
        if (!$r['availability']['available']) {
            return ['ok' => false, 'errors' => ['cab_type' => 'No cab is free for the changed journey. Try another time or cab type.'], 'terms' => $terms, 'alternatives' => $r['alternatives']];
        }
        $draft = $r['draft'];
        $promo = Money::toPence($b['promo_discount']);
        $draft['quote']['promo_discount'] = $promo;
        $draft['quote']['total'] = max(0, $draft['quote']['total'] - $promo);
        $old = Money::toPence($b['total_amount']);
        return ['ok' => true, 'errors' => [], 'terms' => $terms, 'draft' => $draft, 'old_total' => $old, 'new_total' => $draft['quote']['total'], 'difference' => $draft['quote']['total'] - $old, 'changes' => self::changes($b, $draft)];
    }

    /** Human readable list of what changes. @return list<string> */
    public static function changes(array $b, array $d): array
    {
        $out = [];
        if ((int) $b['pickup_place_id'] !== (int) $d['pickup_place_id']) {
            $out[] = 'Pickup: ' . $b['pickup_address'] . ' → ' . $d['pickup_address'];
        }
        if ((string) $b['dropoff_address'] !== (string) $d['dropoff_address']) {
            $out[] = 'Destination: ' . ($b['dropoff_address'] ?? '–') . ' → ' . ($d['dropoff_address'] ?? '–');
        }
        if ((string) $b['via_address'] !== (string) ($d['via_address'] ?? '')) {
            $out[] = 'Extra stop: ' . ($b['via_address'] ?: '–') . ' → ' . ($d['via_address'] ?: '–');
        }
        if ($b['pickup_at'] !== $d['pickup_at'] && $d['when'] !== 'asap') {
            $out[] = 'Pickup time: ' . dt($b['pickup_at'], 'D j M H:i') . ' → ' . dt($d['pickup_at'], 'D j M H:i');
        }
        if ((int) $b['passengers'] !== (int) $d['passengers']) {
            $out[] = 'Passengers: ' . $b['passengers'] . ' → ' . $d['passengers'];
        }
        if ($b['type_code'] !== $d['cab_type']) {
            $out[] = 'Cab type: ' . $b['cab_name'] . ' → ' . $d['cab_name'];
        }
        if ((string) $b['flight_number'] !== (string) ($d['flight_number'] ?? '')) {
            $out[] = 'Flight: ' . ($b['flight_number'] ?: '–') . ' → ' . ($d['flight_number'] ?: '–');
        }
        if ((bool) $b['meet_and_greet'] !== (bool) $d['meet_greet']) {
            $out[] = 'Meet & greet: ' . ($d['meet_greet'] ? 'added' : 'removed');
        }
        if ($b['service_type'] === 'daily_hire' && ((string) $b['planned_itinerary'] !== (string) $d['planned_itinerary'] || (float) $b['hire_days'] !== (float) $d['hire_days'])) {
            $out[] = 'Hire: ' . $d['hire_days'] . ' day(s), route ' . $d['planned_itinerary'];
        }
        return $out;
    }

    /**
     * Save the change and settle the price difference (F8).
     *
     * @param 'customer'|'staff' $by
     * @return array{ok:bool, message:string, errors?:array<string,string>}
     */
    public function amend(int $bookingId, array $in, string $by, ?int $staffId = null, ?string $reason = null): array
    {
        $now = Clock::now();
        try {
            return Database::transaction(function () use ($bookingId, $in, $by, $staffId, $reason, $now) {
                $b = Database::one('SELECT b.*, t.name AS cab_name FROM bookings b JOIN vehicle_types t ON t.type_code = b.type_code WHERE b.booking_id = ? FOR UPDATE', [$bookingId]);
                if (!$b) {
                    return ['ok' => false, 'message' => 'Booking not found.'];
                }
                // D3: one change at a time per cab type, like a new booking.
                Database::all('SELECT vehicle_id FROM vehicles WHERE type_code IN (?, ?) FOR UPDATE', [$b['type_code'], $in['cab_type'] ?? $b['type_code']]);
                $p = self::preview($b, $in, $now);
                if (!$p['ok']) {
                    return ['ok' => false, 'message' => reset($p['errors']), 'errors' => $p['errors']];
                }
                $d = $p['draft'];
                $q = $d['quote'];
                $diff = $p['difference'];
                $changes = $p['changes'];
                if (!$changes && $diff === 0) {
                    return ['ok' => false, 'message' => 'Nothing was changed.', 'errors' => ['general' => 'Nothing was changed.']];
                }

                $new = [
                    'service_type'      => $q['service_type'],
                    'type_code'         => $d['cab_type'],
                    'pickup_place_id'   => $d['pickup_place_id'],
                    'dropoff_place_id'  => $d['dropoff_place_id'],
                    'pickup_address'    => $d['pickup_address'],
                    'dropoff_address'   => $d['dropoff_address'],
                    'via_place_id'      => $d['via_place_id'],
                    'via_address'       => $d['via_address'],
                    'pickup_at'         => $d['when'] === 'asap' ? $b['pickup_at'] : $d['pickup_at'],
                    'duration_minutes'  => (int) $d['duration'],
                    'passengers'        => (int) $d['passengers'],
                    'flight_number'     => $d['flight_number'] ?? null,
                    'flight_type'       => $d['flight_type'] ?? null,
                    'meet_and_greet'    => !empty($d['meet_greet']) ? 1 : 0,
                    'hire_days'         => $d['hire_days'],
                    'daily_hire_type'   => $d['hire_type'],
                    'planned_itinerary' => $d['planned_itinerary'],
                    'distance_miles'    => $d['service'] === 'daily_hire' ? null : $d['miles'],
                    'planned_miles'     => $d['planned_miles'],
                    'nights_count'      => $q['nights'],
                    'base_fare'         => Money::toDecimal($q['base_fare']),
                    'surcharges'        => Money::toDecimal($q['surcharges']),
                    'online_discount'   => Money::toDecimal($q['online_discount']),
                    'total_amount'      => Money::toDecimal($q['total']),
                ];
                $oldValues = array_intersect_key($b, $new);
                Database::update('bookings', $new, 'booking_id = ?', [$bookingId]);
                if ($p['terms']['stage'] === 'before' && $b['service_type'] === 'daily_hire' || $d['service'] === 'daily_hire' && $p['terms']['stage'] === 'before') {
                    Database::query("DELETE FROM booking_legs WHERE booking_id = ? AND status = 'scheduled'", [$bookingId]);
                    if ($d['service'] === 'daily_hire') {
                        $start = new DateTimeImmutable($new['pickup_at']);
                        for ($i = 0; $i < max(1, (int) $d['hire_days']); $i++) {
                            Database::insert('booking_legs', ['booking_id' => $bookingId, 'day_number' => $i + 1, 'leg_date' => $start->modify("+$i day")->format('Y-m-d'),
                                'driver_id' => $b['driver_id'], 'vehicle_id' => $b['vehicle_id']]);
                        }
                    }
                }

                $settled = self::settle($b, $diff, $p['terms']['stage']);
                if (!$settled['ok']) {
                    // F8: the extra charge failed, so the change is not saved.
                    throw new BookingRefused($settled['message']);
                }

                Database::insert('booking_changes', [
                    'booking_id'          => $bookingId,
                    'changed_by_staff_id' => $by === 'staff' ? $staffId : null,
                    'change_type'         => $by === 'staff' ? 'staff_amend' : 'customer_amend',
                    'reason'              => $reason,
                    'old_values'          => json_encode($oldValues, JSON_UNESCAPED_UNICODE),
                    'new_values'          => json_encode($new, JSON_UNESCAPED_UNICODE),
                    'price_difference'    => Money::toDecimal($diff),
                    'created_at'          => $now->format('Y-m-d H:i:s'),
                ]);
                Audit::log('booking_amended', 'booking', $bookingId, $reason, ['by' => $by, 'changes' => $changes, 'difference' => Money::toDecimal($diff)], $staffId);

                // I7: an assigned driver or cab who no longer fits is shown to Control Centre on the reassign alerts.
                $alert = false;
                foreach (ReassignAlerts::all($now) as $a) {
                    $alert = $alert || (int) $a['booking']['booking_id'] === $bookingId;
                }
                $msg = $b['booking_ref'] . ' amended. ' . $settled['message'] . ($alert ? ' Control Centre has been alerted to reassign the driver.' : '');
                Notifier::amended($bookingId, $changes, $settled['message']);
                return ['ok' => true, 'message' => trim($msg)];
            });
        } catch (BookingRefused $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'errors' => ['general' => $e->getMessage()]];
        }
    }

    /**
     * US-38: staff amend for an identified caller under the same rules, with a required reason that
     * is stored with the staff member and the time (I10, M5).
     *
     * @return array{ok:bool, message:string, errors?:array<string,string>}
     */
    public function amendForStaff(int $bookingId, array $in, int $staffId, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Give the reason for the change (I10).', 'errors' => ['reason' => 'Give the reason for the change (I10).']];
        }
        return $this->amend($bookingId, $in, 'staff', $staffId, mb_substr($reason, 0, 255));
    }

    /** @return array{ok:bool, message:string} */
    private static function settle(array $b, int $diff, string $stage): array
    {
        if ($diff === 0) {
            return ['ok' => true, 'message' => 'The price is unchanged.'];
        }
        if ($b['payment_option'] === 'pay_driver') {
            return ['ok' => true, 'message' => sprintf('The amount to pay the driver is now %s.', money(Money::toPence($b['total_amount']) + $diff))];
        }
        if ($diff > 0) {
            if ($stage === 'on_the_way') {
                return ['ok' => true, 'message' => sprintf('The driver is on the way, so the driver collects the extra %s.', money($diff))];
            }
            $r = CardGateway::charge((string) $b['payment_token'], $diff);
            CardPayment::recordPayment((int) $b['booking_id'], null, 'fare', $diff, $r['ok'] ? 'succeeded' : 'failed', $r['ref'] ?? null);
            if (!$r['ok']) {
                return ['ok' => false, 'message' => sprintf('The extra %s could not be charged to your card, so nothing was changed.', money($diff))];
            }
            return ['ok' => true, 'message' => sprintf('The extra %s was charged to the card used to pay.', money($diff))];
        }
        $refund = -$diff;
        $charge = Database::one("SELECT * FROM payments WHERE booking_id = ? AND purpose = 'fare' AND direction = 'in' AND status = 'succeeded' ORDER BY payment_id LIMIT 1", [$b['booking_id']]);
        $r = CardGateway::refund((string) ($charge['provider_ref'] ?? ''), $refund);
        CardPayment::recordPayment((int) $b['booking_id'], isset($charge['card_id']) ? (int) $charge['card_id'] : null, 'refund', $refund, 'succeeded', $r['ref'] ?? null, 'refund');
        return ['ok' => true, 'message' => sprintf('%s was refunded to the card used to pay.', money($refund))];
    }
}
