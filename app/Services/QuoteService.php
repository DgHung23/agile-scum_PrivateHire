<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\RouteService;
use App\Core\Database;
use App\Models\Tariff;
use DateTimeImmutable;

/**
 * US-11 Get Fare Quote. Turns the journey form into a priced, availability-checked draft.
 * The same draft is used by the online booking (US-12) and the phone booking (US-08), so both
 * channels share one set of rules.
 */
final class QuoteService
{
    /** ASAP: the cab is expected about 15 minutes after booking. */
    public const ASAP_ETA_MINUTES = 15;
    public const MAX_HIRE_DAYS = 6;

    public function __construct(private AvailabilityService $availability = new AvailabilityService())
    {
    }

    /**
     * $tariff, $excludeBookingId and $fixedPickupAt are used when a booking is amended (US-37): the tariff of the
     * booking applies (E9), the booking does not block itself and an unchanged pickup is not checked again.
     *
     * @return array{errors:array<string,string>, draft:?array, availability:?array, alternatives:?array}
     */
    public function build(array $in, bool $online, DateTimeImmutable $now, ?array $tariff = null, ?int $excludeBookingId = null, ?string $fixedPickupAt = null): array
    {
        $errors = [];
        $service = $in['service'] ?? '';
        if (!isset(FareCalculator::SERVICES[$service])) {
            $errors['service'] = 'Choose a service.';
        }
        $types = array_column(Database::all('SELECT * FROM vehicle_types'), null, 'type_code');
        $cab = $in['cab_type'] ?? '';
        if (!isset($types[$cab])) {
            $errors['cab_type'] = 'Choose a cab type.';
        }
        $passengers = (int) ($in['passengers'] ?? 0);
        if ($passengers < 1) {
            $errors['passengers'] = 'Enter the number of passengers.';
        } elseif (isset($types[$cab]) && $passengers > (int) $types[$cab]['seats']) {
            // C4: passengers must not exceed the seats; a bigger cab than needed is allowed.
            $errors['passengers'] = sprintf('A %s has %d seats. Choose a bigger cab or fewer passengers.', $types[$cab]['name'], $types[$cab]['seats']);
        }

        $pickup = RouteService::place((int) ($in['pickup_place_id'] ?? 0));
        if (!$pickup) {
            $errors['pickup_place_id'] = 'Choose the pickup.';
        }

        // When: ASAP or a date and time.
        $when = ($in['when'] ?? 'advance') === 'asap' && $service !== 'daily_hire' ? 'asap' : 'advance';
        $pickupAt = null;
        if ($fixedPickupAt !== null) {
            $pickupAt = new DateTimeImmutable($fixedPickupAt);
        } elseif ($when === 'asap') {
            $pickupAt = $now->modify('+' . self::ASAP_ETA_MINUTES . ' minutes');
        } else {
            $pickupAt = DateTimeImmutable::createFromFormat('Y-m-d H:i', trim(($in['date'] ?? '') . ' ' . ($in['time'] ?? ''))) ?: null;
            if (!$pickupAt) {
                $errors['date'] = 'Enter the date and time of the pickup.';
            } elseif ($err = BookingService::advanceWindowError($pickupAt, $now)) {
                // C3: at least 30 minutes and at most 90 days ahead.
                $errors['date'] = $err;
            }
        }

        $draft = [
            'service'       => $service,
            'when'          => $when,
            'cab_type'      => $cab,
            'cab_name'      => $types[$cab]['name'] ?? $cab,
            'passengers'    => $passengers,
            'pickup_place_id' => $pickup['place_id'] ?? null,
            'pickup_address'  => $pickup ? $pickup['name'] . ', ' . $pickup['area'] : '',
            'dropoff_place_id' => null,
            'dropoff_address'  => null,
            'via_place_id'   => null,
            'via_address'    => null,
            'airport_pickup' => false,
            'meet_greet'    => false,
            'flight_number' => null,
            'flight_type'   => null,
            'hire_days'     => null,
            'hire_type'     => null,
            'planned_miles' => null,
            'planned_itinerary' => null,
            'online'        => $online,
        ];

        if ($service === 'daily_hire') {
            $draft = $this->dailyHire($in, $draft, $pickup, $errors);
        } elseif ($service !== '') {
            $draft = $this->transfer($in, $draft, $pickup, $service, $errors);
        }

        if ($errors) {
            return ['errors' => $errors, 'draft' => null, 'availability' => null, 'alternatives' => null];
        }

        $draft['pickup_at'] = $pickupAt->format('Y-m-d H:i:s');
        $tariff = $tariff ?? Tariff::current();
        $calc = new FareCalculator($tariff);
        $draft['tariff_id'] = $tariff['tariff_id'];
        $draft['quote'] = $calc->quote([
            'service'        => $service,
            'miles'          => $draft['miles'] ?? 0,
            'cab_type'       => $cab,
            'online'         => $online,
            'airport_pickup' => $draft['airport_pickup'],
            'meet_greet'     => $draft['meet_greet'],
            'hire_days'      => $draft['hire_days'],
            'planned_miles'  => $draft['planned_miles'],
            'hire_type'      => $draft['hire_type'],
        ]);

        // US-14: is a suitable cab free? ASAP needs a pair on shift and free now (C3).
        $start = $when === 'asap' ? $now : $pickupAt;
        $windows = AvailabilityService::windows($start, $draft['duration'], (float) ($draft['hire_days'] ?? 0));
        $samePair = $draft['hire_type'] === 'away';
        $availability = $this->availability->check($cab, $windows, $samePair, $excludeBookingId);
        $alternatives = null;
        if (!$availability['available']) {
            $alternatives = $this->availability->alternatives($cab, $start, $draft['duration'], (float) ($draft['hire_days'] ?? 0), $passengers, $samePair, $now);
        }

        return ['errors' => [], 'draft' => $draft, 'availability' => $availability, 'alternatives' => $alternatives];
    }

    private function transfer(array $in, array $draft, ?array $pickup, string $service, array &$errors): array
    {
        $drop = RouteService::place((int) ($in['dropoff_place_id'] ?? 0));
        if (!$drop) {
            $errors['dropoff_place_id'] = 'Choose the destination.';
            return $draft;
        }
        if ($pickup && $pickup['place_id'] === $drop['place_id']) {
            // C5
            $errors['dropoff_place_id'] = 'Pickup and destination must be different.';
            return $draft;
        }
        if ($service === 'airport' && $pickup && $pickup['place_type'] !== 'airport' && $drop['place_type'] !== 'airport') {
            $errors['dropoff_place_id'] = 'An airport transfer must start or end at an airport.';
        }
        if ($service === 'hotel' && $pickup && $pickup['place_type'] !== 'hotel' && $drop['place_type'] !== 'hotel') {
            $errors['dropoff_place_id'] = 'A hotel transfer must start or end at a hotel.';
        }
        $draft['dropoff_place_id'] = $drop['place_id'];
        $draft['dropoff_address'] = $drop['name'] . ', ' . $drop['area'];
        // I4: an optional extra stop on the way (added by amending, US-37).
        $via = null;
        if (!empty($in['via_place_id'])) {
            $via = RouteService::place((int) $in['via_place_id']);
            if (!$via || $via['place_id'] === $drop['place_id'] || ($pickup && $via['place_id'] === $pickup['place_id'])) {
                $errors['via_place_id'] = 'The extra stop must be different from the pickup and the destination.';
                return $draft;
            }
            $draft['via_place_id'] = $via['place_id'];
            $draft['via_address'] = $via['name'] . ', ' . $via['area'];
        }
        if ($pickup) {
            $route = array_filter([$pickup['place_id'], $via['place_id'] ?? null, $drop['place_id']]);
            $draft['miles'] = RouteService::routeMiles(array_values($route));
            $draft['duration'] = AvailabilityService::transferMinutes($draft['miles']);
            $draft['airport_pickup'] = $service === 'airport' && $pickup['place_type'] === 'airport';
            $draft['airport_type'] = $pickup['airport_type'];
        }
        if ($draft['airport_pickup']) {
            // C6: an airport pickup needs the flight number; the pickup follows the landing time.
            $flight = strtoupper(preg_replace('/\s+/', '', (string) ($in['flight_number'] ?? '')));
            if ($flight === '') {
                $errors['flight_number'] = 'Enter the flight number for an airport pickup.';
            } elseif (!preg_match('/^[A-Z0-9]{2}[0-9]{1,4}[A-Z]?$/', $flight)) {
                $errors['flight_number'] = 'Enter a flight number such as BA117.';
            }
            if (($in['when'] ?? '') === 'asap') {
                $errors['date'] = 'For an airport pickup enter the date and time the flight lands.';
            }
            $draft['flight_number'] = $flight;
            $draft['flight_type'] = $pickup['airport_type'];
            // C1: Meet & greet only for an airport pickup.
            $draft['meet_greet'] = !empty($in['meet_greet']);
        }
        return $draft;
    }

    private function dailyHire(array $in, array $draft, ?array $pickup, array &$errors): array
    {
        $days = (float) ($in['hire_days'] ?? 0);
        $type = ($in['hire_type'] ?? 'london') === 'away' ? 'away' : 'london';
        if (!in_array($days, [0.5, 1.0, 2.0, 3.0, 4.0, 5.0, 6.0], true)) {
            $errors['hire_days'] = 'Choose half a day or 1 to 6 days.';
        }
        if ($type === 'away' && $days < 2) {
            $errors['hire_type'] = 'A trip away with an overnight stay needs at least 2 days.';
        }
        // Planned route: pickup, then up to three stops; the system works out the miles (E8).
        $stops = array_values(array_filter(array_map('intval', (array) ($in['stops'] ?? []))));
        if (!$stops) {
            $errors['stops'] = 'Choose at least one place on the planned route.';
        }
        if ($errors || !$pickup) {
            return $draft;
        }
        $route = array_merge([(int) $pickup['place_id']], $stops);
        if (!empty($in['return_to_start'])) {
            $route[] = (int) $pickup['place_id'];
        }
        $routeMiles = RouteService::routeMiles($route);
        $names = array_map(fn ($id) => RouteService::place($id)['name'], $route);

        $draft['hire_days'] = $days;
        $draft['hire_type'] = $type;
        // London hire repeats the planned route each day; a trip away covers it once (C8).
        $draft['planned_miles'] = $type === 'london' ? round($routeMiles * max($days, 1), 1) : $routeMiles;
        $draft['planned_itinerary'] = implode(' → ', $names) . ($type === 'london' && $days > 1 ? ' (each day)' : '');
        $draft['dropoff_address'] = end($names);
        $draft['miles'] = $draft['planned_miles'];
        $draft['duration'] = AvailabilityService::hireDayMinutes($days);
        return $draft;
    }
}
