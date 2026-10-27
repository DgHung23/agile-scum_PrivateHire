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
