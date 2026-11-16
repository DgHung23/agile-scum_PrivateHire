<?php
declare(strict_types=1);

namespace App\Controllers\CallCentre;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Booking;
use App\Models\Customer;
use App\Services\CallerVerification;

/**
 * US-05 Find Customer Booking (B1, B2, I10, F3). Only the bookings of the caller identified in
 * this call can be listed or opened.
 */
final class CustomerBookingsController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function index(string $id): void
    {
        $this->requireOpen((int) $id);
        $ref = strtoupper(trim((string) $this->input('ref', '')));
        if ($ref !== '') {
            $this->redirect('/callcentre/bookings/' . urlencode($ref));
        }
        $bookings = Database::all(
            'SELECT b.*, t.name AS cab_name FROM bookings b JOIN vehicle_types t ON t.type_code = b.type_code
              WHERE b.customer_id = ? ORDER BY b.pickup_at DESC, b.booking_id DESC',
            [(int) $id]
        );
        $this->view('callcentre/bookings', [
            'title'    => 'Bookings',
            'customer' => Customer::find((int) $id),
            'bookings' => $bookings,
        ]);
    }

    public function show(string $ref): void
    {
        $b = Booking::findByRef($ref);
        $call = CallerVerification::current();
        if (!$call) {
            Session::flash('error', 'Identify the caller before opening a booking.');
            $this->redirect('/callcentre');
        }
        if (!$b || (int) $b['customer_id'] !== (int) $call['customer_id']) {
            // Never confirm that a reference exists for somebody else.
            Session::flash('error', 'No booking ' . strtoupper($ref) . ' for this caller.');
            $this->redirect('/callcentre/customers/' . $call['customer_id'] . '/bookings');
        }
        Audit::log('booking_opened', 'booking', (int) $b['booking_id']);
        $fees = Database::all('SELECT * FROM booking_fees WHERE booking_id = ? ORDER BY fee_id', [$b['booking_id']]);
        $driver = $b['driver_id'] ? Database::one(
            'SELECT d.full_name, v.registration_no, v.colour, v.make, v.model FROM drivers d JOIN vehicles v ON v.vehicle_id = ? WHERE d.driver_id = ?',
            [$b['vehicle_id'], $b['driver_id']]
        ) : null;
        $this->view('callcentre/booking', ['title' => 'Booking ' . $b['booking_ref'], 'b' => $b, 'fees' => $fees, 'driver' => $driver]);
    }

    private function requireOpen(int $customerId): void
    {
        if (!CallerVerification::isOpen($customerId)) {
            Session::flash('error', 'Verify the caller first.');
            $this->redirect("/callcentre/customers/$customerId/verify");
        }
    }
}
