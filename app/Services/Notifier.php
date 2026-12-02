<?php
declare(strict_types=1);

namespace App\Services;

use App\Adapters\Messenger;
use App\Core\Database;
use App\Core\Money;
use App\Models\Booking;

/**
 * Customer messages about a booking (section G). Each message goes by the channel chosen at
 * booking (G1); phone and walk-in bookings, and customers without an email, get SMS.
 */
final class Notifier
{
    /** G2 / US-23: sent when a booking becomes Confirmed (online or by staff). */
    public static function bookingConfirmed(int $bookingId): void
    {
        $b = Booking::find($bookingId);
        $c = Database::one('SELECT * FROM customers WHERE customer_id = ?', [$b['customer_id']]);
        $when = $b['booking_type'] === 'asap' ? 'as soon as possible (about ' . dt($b['pickup_at'], 'H:i') . ')' : dt($b['pickup_at'], 'D j M Y') . ' at ' . dt($b['pickup_at'], 'H:i');
        $to = $b['service_type'] === 'daily_hire' ? 'Route: ' . $b['planned_itinerary'] : ($b['via_address'] ? 'Via: ' . $b['via_address'] . ', to: ' : 'To: ') . $b['dropoff_address'];
        $price = money(Money::toPence($b['total_amount'])) . ($b['payment_option'] === 'pay_driver' ? ' (pay the driver)' : ' (paid)');

        $lines = [
            'Booking ' . $b['booking_ref'] . ' is confirmed.',
            'From: ' . $b['pickup_address'],
            $to,
            'When: ' . $when,
            'Cab: ' . $b['cab_name'],
            'Price: ' . $price,
        ];
        self::send($b, $c, 'Booking ' . $b['booking_ref'] . ' confirmed', $lines, 'booking_confirmed');
    }

    /** G3 / US-24: sent as soon as a driver is assigned or reassigned. */
    public static function driverDetails(int $bookingId): void
    {
        $b = Booking::find($bookingId);
        if (!$b || !$b['driver_id'] || !$b['vehicle_id']) {
            return;
        }
        $c = Database::one('SELECT * FROM customers WHERE customer_id = ?', [$b['customer_id']]);
        $d = Database::one('SELECT full_name FROM drivers WHERE driver_id = ?', [$b['driver_id']]);
        $v = Database::one('SELECT registration_no, colour, make, model FROM vehicles WHERE vehicle_id = ?', [$b['vehicle_id']]);
        $lines = [
            'Your driver for booking ' . $b['booking_ref'] . ' (' . dt($b['pickup_at'], 'D j M H:i') . ') is ' . $d['full_name'] . '.',
            'Car: ' . $v['colour'] . ' ' . $v['make'] . ' ' . $v['model'] . ', registration ' . $v['registration_no'] . '.',
            'Only get into a car with this registration.',
        ];
        self::send($b, $c, 'Your driver for booking ' . $b['booking_ref'], $lines, 'driver_details');
    }

    /** G5 / US-35: the booking (or a hire day) was cancelled, with the refund or fee. */
    public static function cancelled(int $bookingId, string $outcome): void
    {
        $b = Booking::find($bookingId);
        $c = Database::one('SELECT * FROM customers WHERE customer_id = ?', [$b['customer_id']]);
        $lines = [
            'Booking ' . $b['booking_ref'] . ' (' . dt($b['pickup_at'], 'D j M H:i') . ') has been cancelled.',
            $outcome,
        ];
        self::send($b, $c, 'Booking ' . $b['booking_ref'] . ' cancelled', $lines, 'booking_cancelled');
    }

    /** G5 / US-37: the booking was amended, with what changed and how the price difference was settled. */
    public static function amended(int $bookingId, array $changes, string $settlement): void
    {
        $b = Booking::find($bookingId);
        $c = Database::one('SELECT * FROM customers WHERE customer_id = ?', [$b['customer_id']]);
        $lines = array_merge(['Booking ' . $b['booking_ref'] . ' has been amended.'], $changes, [
            'New price: ' . money(Money::toPence($b['total_amount'])) . '.',
            $settlement,
        ]);
        self::send($b, $c, 'Booking ' . $b['booking_ref'] . ' amended', $lines, 'booking_amended');
    }

    /** Send by the booking's channel: email only for online bookings that chose it (G1, B3). */
    public static function send(array $b, array $c, string $subject, array $lines, string $type): void
    {
        $meta = ['customer_id' => $c['customer_id'], 'booking_id' => $b['booking_id'], 'type' => $type];
        $useEmail = $b['channel'] === 'online' && $b['notify_channel'] === 'email' && $c['email'];
        if ($useEmail) {
            $body = "Hello {$c['full_name']},\n\n" . implode("\n", $lines) . "\n\nPrivateHire Cars";
            Messenger::email($c['email'], $subject, $body, $meta);
        } else {
            Messenger::sms($c['mobile'], 'PrivateHire Cars: ' . implode(' ', $lines), $meta);
        }
    }
}
