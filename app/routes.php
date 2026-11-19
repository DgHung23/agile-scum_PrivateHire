<?php
/** @var App\Core\Router $router */

use App\Controllers\HomeController;

// ---- Customer app (Visitor / Customer) -------------------------------------------------
$router->get('/', [HomeController::class, 'index']);
$router->get('/quote', [App\Controllers\QuoteController::class, 'form']);
$router->post('/quote', [App\Controllers\QuoteController::class, 'submit']);
$router->get('/quote/result', [App\Controllers\QuoteController::class, 'result']);
$router->get('/register', [App\Controllers\RegisterController::class, 'form']);
$router->post('/register', [App\Controllers\RegisterController::class, 'submit']);
$router->get('/register/verify', [App\Controllers\RegisterController::class, 'verifyForm']);
$router->post('/register/verify', [App\Controllers\RegisterController::class, 'verify']);
$router->post('/register/resend', [App\Controllers\RegisterController::class, 'resend']);
$router->get('/login', [App\Controllers\LoginController::class, 'form']);
$router->post('/login', [App\Controllers\LoginController::class, 'submit']);
$router->post('/logout', [App\Controllers\LoginController::class, 'logout']);
$router->get('/password/forgot', [App\Controllers\PasswordResetController::class, 'forgotForm']);
$router->post('/password/forgot', [App\Controllers\PasswordResetController::class, 'forgot']);
$router->get('/password/reset/{token}', [App\Controllers\PasswordResetController::class, 'resetForm']);
$router->post('/password/reset/{token}', [App\Controllers\PasswordResetController::class, 'reset']);
$router->get('/password/otp', [App\Controllers\PasswordResetController::class, 'otpForm']);
$router->post('/password/otp', [App\Controllers\PasswordResetController::class, 'otp']);
$router->get('/pay/{token}', [App\Controllers\PayLinkController::class, 'show']);
$router->post('/pay/{token}', [App\Controllers\PayLinkController::class, 'pay']);
$customer = ['auth' => 'customer'];
$router->get('/book', [App\Controllers\BookingController::class, 'show'], $customer);
$router->post('/book', [App\Controllers\BookingController::class, 'confirm'], $customer);
$router->get('/book/confirmed/{ref}', [App\Controllers\BookingController::class, 'confirmed'], $customer);
$router->get('/my/bookings', [App\Controllers\MyBookingsController::class, 'index'], $customer);
$router->get('/my/bookings/{ref}', [App\Controllers\MyBookingsController::class, 'show'], $customer);
$router->get('/my/bookings/{ref}/cancel', [App\Controllers\CancelController::class, 'form'], $customer);
$router->post('/my/bookings/{ref}/cancel', [App\Controllers\CancelController::class, 'cancel'], $customer);
$router->get('/my/balance', [App\Controllers\BalanceController::class, 'show'], $customer);
$router->post('/my/balance/pay', [App\Controllers\BalanceController::class, 'pay'], $customer);
$router->get('/my/balance/receipt/{ref}', [App\Controllers\BalanceController::class, 'receipt'], $customer);

// ---- Staff app (each route lists the roles that may open it, N5) -------------------
$allStaff = ['roles' => ['callcentre', 'control', 'driver', 'manager', 'admin']];
$router->get('/staff/login', [App\Controllers\StaffAuthController::class, 'form']);
$router->post('/staff/login', [App\Controllers\StaffAuthController::class, 'submit']);
$router->post('/staff/logout', [App\Controllers\StaffAuthController::class, 'logout']);
$router->get('/staff', [App\Controllers\StaffAuthController::class, 'home'], $allStaff);
$control = ['roles' => ['control']];
$router->get('/control/vehicles', [App\Controllers\Control\VehicleController::class, 'index'], $control);
$router->get('/control/vehicles/new', [App\Controllers\Control\VehicleController::class, 'create'], $control);
$router->post('/control/vehicles', [App\Controllers\Control\VehicleController::class, 'store'], $control);
$router->get('/control/vehicles/{id}/edit', [App\Controllers\Control\VehicleController::class, 'edit'], $control);
$router->post('/control/vehicles/{id}', [App\Controllers\Control\VehicleController::class, 'update'], $control);
$router->get('/control/drivers', [App\Controllers\Control\DriverController::class, 'index'], $control);
$router->get('/control/drivers/new', [App\Controllers\Control\DriverController::class, 'create'], $control);
$router->post('/control/drivers', [App\Controllers\Control\DriverController::class, 'store'], $control);
$router->get('/control/drivers/{id}/edit', [App\Controllers\Control\DriverController::class, 'edit'], $control);
$router->post('/control/drivers/{id}', [App\Controllers\Control\DriverController::class, 'update'], $control);
$router->get('/control/queue', [App\Controllers\Control\QueueController::class, 'index'], $control);
$router->get('/control/bookings/{id}/assign', [App\Controllers\Control\AssignController::class, 'form'], $control);
$router->post('/control/bookings/{id}/assign', [App\Controllers\Control\AssignController::class, 'assign'], $control);
$driver = ['roles' => ['driver']];
$router->get('/driver', [App\Controllers\Driver\TripController::class, 'index'], $driver);
$router->get('/driver/trips/{id}', [App\Controllers\Driver\TripController::class, 'show'], $driver);
$router->post('/driver/trips/{id}/status', [App\Controllers\Driver\StatusController::class, 'update'], $driver);
$router->post('/driver/trips/{id}/payment', [App\Controllers\Driver\CollectionController::class, 'store'], $driver);
$router->get('/control/live', [App\Controllers\Control\LiveController::class, 'index'], $control);
$router->post('/control/bookings/{id}/no-show', [App\Controllers\Control\NoShowController::class, 'record'], $control);
$router->post('/control/bookings/{id}/extend-wait', [App\Controllers\Control\NoShowController::class, 'extend'], $control);
$callcentre = ['roles' => ['callcentre']];
$router->get('/callcentre', [App\Controllers\CallCentre\CallerController::class, 'search'], $callcentre);
$router->post('/callcentre/end-call', [App\Controllers\CallCentre\CallerController::class, 'endCall'], $callcentre);
$router->get('/callcentre/customers/new', [App\Controllers\CallCentre\NewCustomerController::class, 'form'], $callcentre);
$router->post('/callcentre/customers', [App\Controllers\CallCentre\NewCustomerController::class, 'submit'], $callcentre);
$router->get('/callcentre/customers/new/verify', [App\Controllers\CallCentre\NewCustomerController::class, 'verifyForm'], $callcentre);
$router->post('/callcentre/customers/new/verify', [App\Controllers\CallCentre\NewCustomerController::class, 'verify'], $callcentre);
$router->post('/callcentre/customers/new/resend', [App\Controllers\CallCentre\NewCustomerController::class, 'resend'], $callcentre);
$router->get('/callcentre/customers/{id}/verify', [App\Controllers\CallCentre\CallerController::class, 'verifyForm'], $callcentre);
$router->post('/callcentre/customers/{id}/verify', [App\Controllers\CallCentre\CallerController::class, 'verify'], $callcentre);
$router->post('/callcentre/customers/{id}/otp', [App\Controllers\CallCentre\CallerController::class, 'sendOtp'], $callcentre);
$router->post('/callcentre/customers/{id}/otp/check', [App\Controllers\CallCentre\CallerController::class, 'checkOtp'], $callcentre);
$router->get('/callcentre/customers/{id}', [App\Controllers\CallCentre\CallerController::class, 'profile'], $callcentre);
$router->get('/control/alerts', [App\Controllers\Control\AssignController::class, 'alerts'], $control);
$router->get('/callcentre/customers/{id}/bookings', [App\Controllers\CallCentre\CustomerBookingsController::class, 'index'], $callcentre);
$router->get('/callcentre/bookings/{ref}', [App\Controllers\CallCentre\CustomerBookingsController::class, 'show'], $callcentre);
$router->get('/callcentre/book', [App\Controllers\CallCentre\PhoneBookingController::class, 'form'], $callcentre);
$router->post('/callcentre/book/quote', [App\Controllers\CallCentre\PhoneBookingController::class, 'quote'], $callcentre);
$router->get('/callcentre/book/review', [App\Controllers\CallCentre\PhoneBookingController::class, 'review'], $callcentre);
$router->post('/callcentre/book/confirm', [App\Controllers\CallCentre\PhoneBookingController::class, 'confirm'], $callcentre);
$router->post('/callcentre/customers/{id}/balance-link', [App\Controllers\CallCentre\PaymentLinkController::class, 'sendBalance'], $callcentre);
$router->get('/callcentre/links/{id}', [App\Controllers\CallCentre\PaymentLinkController::class, 'status'], $callcentre);
$router->post('/callcentre/links/{id}/resend', [App\Controllers\CallCentre\PaymentLinkController::class, 'resend'], $callcentre);
$router->post('/callcentre/links/{id}/pay-driver', [App\Controllers\CallCentre\PaymentLinkController::class, 'payDriver'], $callcentre);
$router->get('/callcentre/bookings/{ref}/cancel', [App\Controllers\CallCentre\CancelForCustomerController::class, 'form'], $callcentre);
$router->post('/callcentre/bookings/{ref}/cancel', [App\Controllers\CallCentre\CancelForCustomerController::class, 'cancel'], $callcentre);

// ---- Dev tools (prototype only) --------------------------------------------------------
$router->get('/dev', [App\Controllers\DevController::class, 'index']);
$router->post('/dev/clock', [App\Controllers\DevController::class, 'setClock']);
$router->post('/dev/landing', [App\Controllers\DevController::class, 'setLanding']);
