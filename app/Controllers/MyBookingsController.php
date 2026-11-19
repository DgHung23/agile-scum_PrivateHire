<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\BalanceService;
use App\Core\Database;
use App\Models\Booking;

/** US-03 View My Bookings. A customer only ever sees their own bookings (N5). */
final class MyBookingsController extends Controller
{
    public const UPCOMING = ['confirmed', 'driver_assigned', 'en_route', 'arrived', 'on_board'];

    public function index(): void
    {
        // Bookings made by Call Centre Staff for this customer are included (same customer).
        $all = Database::all(
            'SELECT b.*, t.name AS cab_name FROM bookings b JOIN vehicle_types t ON t.type_code = b.type_code
              WHERE b.customer_id = ? ORDER BY b.pickup_at DESC, b.booking_id DESC',
            [(int) Auth::customerId()]
        );
        $upcoming = array_values(array_filter($all, fn ($b) => in_array($b['status'], self::UPCOMING, true)));
        $past = array_values(array_filter($all, fn ($b) => !in_array($b['status'], self::UPCOMING, true)));
        $this->view('customer/my_bookings', ['title' => 'My bookings', 'upcoming' => $upcoming, 'past' => $past, 'owed' => BalanceService::owed((int) Auth::customerId())]);
    }

    public function show(string $ref): void
    {
        $b = Booking::findForCustomer($ref, (int) Auth::customerId());
        if (!$b) {
            $this->notFound();
        }
        $fees = Database::all('SELECT * FROM booking_fees WHERE booking_id = ? ORDER BY fee_id', [$b['booking_id']]);
        $this->view('customer/my_booking', ['title' => 'Booking ' . $b['booking_ref'], 'b' => $b, 'fees' => $fees]);
    }
}
