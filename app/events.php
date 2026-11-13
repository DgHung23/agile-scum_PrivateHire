<?php
/**
 * Event listeners. Each story that reacts to an event adds its listener here.
 *
 * Events:
 *   booking.confirmed (int $bookingId)   a booking became Confirmed (online or by staff)
 */

use App\Core\Events;

// US-23 Receive Booking Confirmation (G2)
Events::listen('booking.confirmed', [App\Services\Notifier::class, 'bookingConfirmed']);

// US-24 Receive Driver Details (G3): on assignment and on reassignment
Events::listen('booking.driver_assigned', [App\Services\Notifier::class, 'driverDetails']);
