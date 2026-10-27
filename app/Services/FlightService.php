<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Models\Booking;
use DateTimeImmutable;

/**
 * US-13 / C6: an airport pickup follows the real landing time. The prototype simulates flight
 * tracking with a stored landing time that the tester changes on the Dev tools page.
 */
final class FlightService
{
    /** Airport pickups that have not started yet. */
    public static function upcoming(): array
    {
        return Database::all(
            "SELECT booking_id, booking_ref, flight_number, flight_type, pickup_at, actual_landing_at, meet_and_greet, status, driver_id
               FROM bookings
              WHERE flight_number IS NOT NULL AND status IN ('confirmed', 'driver_assigned')
              ORDER BY pickup_at"
        );
    }

    /**
     * Record the real landing time; the pickup time moves with it (C6). If the assigned driver's
     * shift no longer covers the new time, Control Centre is told to reassign (H3).
     *
     * @return string message for the tester
     */
    public static function setLanding(int $bookingId, DateTimeImmutable $landedAt): string
    {
        $b = Booking::find($bookingId);
        if (!$b || !$b['flight_number']) {
            return 'Not an airport pickup.';
        }
        Database::update('bookings', [
            'actual_landing_at' => $landedAt->format('Y-m-d H:i:s'),
            'pickup_at'         => $landedAt->format('Y-m-d H:i:s'),
        ], 'booking_id = ?', [$bookingId]);
        Audit::log('flight_landing_updated', 'booking', $bookingId, 'Flight tracking (simulated)', [
            'flight' => $b['flight_number'], 'old_pickup' => $b['pickup_at'], 'landing' => $landedAt->format('Y-m-d H:i'),
        ]);

        $msg = sprintf('%s: pickup moved to %s.', $b['booking_ref'], $landedAt->format('D j M H:i'));
        if ($b['driver_id']) {
            $driver = Database::one('SELECT * FROM drivers WHERE driver_id = ?', [$b['driver_id']]);
            $shift = ShiftCalendar::shiftContaining($driver, $landedAt);
            $end = $landedAt->modify('+' . (int) $b['duration_minutes'] . ' minutes');
            if (!$shift || $end > ShiftCalendar::latestEnd($driver, $shift)) {
                $msg .= ' The new time is outside ' . $driver['full_name'] . "'s shift: Control Centre must reassign the trip (C6, H3).";
            }
        }
        return $msg;
    }

    /** What the driver must do at pickup (C1). */
    public static function driverNote(array $b): ?string
    {
        if (!empty($b['meet_and_greet'])) {
            return 'Meet at arrivals with name board, help with luggage.';
        }
        return $b['flight_number'] ? 'Airport pickup: follow flight ' . $b['flight_number'] . '.' : null;
    }
}
