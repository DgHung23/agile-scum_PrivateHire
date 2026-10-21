<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Adapters\Messenger;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Customer;
use App\Services\OtpService;

/** US-01 Register Account (A1, A2, A3, A6, N2). */
final class RegisterController extends Controller
{
    public function form(): void
    {
        $this->view('customer/register', ['title' => 'Register']);
    }

    public function submit(): void
    {
        $in = $_POST;
        $v = (new Validator($in))
            ->required('full_name', 'Full name')
            ->required('email', 'Email')->email('email')
            ->required('mobile', 'Mobile number')->mobile('mobile')
            ->required('address_line', 'Address')
            ->required('postcode', 'Postcode')
            ->required('password', 'Password')->minLength('password', 8, 'Password');

        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $mobile = Validator::normaliseMobile((string) ($in['mobile'] ?? ''));

        if (!$v->fails()) {
            $byMobile = Customer::findByMobile($mobile);
            if ($byMobile && !Customer::isActive($byMobile)) {
                // A1: a profile created by Call Centre Staff is activated, not duplicated.
                // Activation in the app is US-09 (after the MVP), so the customer calls us for now.
                $v->add('mobile', 'Our Call Centre already created a profile for this number. Please call us on 020 7946 0000 and we will help you book.');
            } elseif ($byMobile) {
                $v->add('mobile', 'This mobile number is already registered.');
            }
            if (Customer::findByEmail($email)) {
                $v->add('email', 'This email is already registered.');
            }
        }
        if ($v->fails()) {
            $this->back('/register', $v->errors(), $in);
        }

        // The account is created only after the mobile number is verified by OTP (A1, N2).
        Session::set('pending_registration', [
            'full_name'        => trim($in['full_name']),
            'email'            => $email,
            'mobile'           => $mobile,
            'address_line'     => trim($in['address_line']),
            'postcode'         => strtoupper(trim($in['postcode'])),
            'password_hash'    => password_hash($in['password'], PASSWORD_DEFAULT),
            'marketing_opt_in' => !empty($in['marketing_opt_in']) ? 1 : 0,
        ]);
        $sent = (new OtpService())->send($mobile, 'register');
        Session::flash($sent['ok'] ? 'info' : 'error', $sent['ok'] ? 'We sent a 6-digit code to ' . $mobile . '. Enter it to finish registering.' : $sent['message']);
        $this->redirect('/register/verify');
    }

    public function verifyForm(): void
    {
        $pending = Session::get('pending_registration');
        if (!$pending) {
            $this->redirect('/register');
        }
        $this->view('customer/verify_otp', [
            'title'  => 'Verify your mobile',
            'mobile' => $pending['mobile'],
            'action' => '/register/verify',
            'resend' => '/register/resend',
        ]);
    }

    public function verify(): void
    {
        $pending = Session::get('pending_registration');
        if (!$pending) {
            $this->redirect('/register');
        }
        $result = (new OtpService())->verify($pending['mobile'], 'register', (string) $this->input('code', ''));
        if (!$result['ok']) {
            $this->back('/register/verify', ['code' => $result['message']]);
        }
        // Checked again in case the email or number was taken while the code was on its way (A3).
        if (Customer::findByMobile($pending['mobile']) || Customer::findByEmail($pending['email'])) {
            Session::forget('pending_registration');
            Session::flash('error', 'This email or mobile number is already registered. Please log in.');
            $this->redirect('/login');
        }

        $id = Customer::create($pending + ['created_channel' => 'online']);
        Session::forget('pending_registration');

        // A2: confirmation email.
        Messenger::email(
            $pending['email'],
            'Welcome to PrivateHire Cars',
            "Hello {$pending['full_name']},\n\nYour PrivateHire Cars account is ready. You can now book a minicab online any time and get 15% off every online booking.\n\nPrivateHire Cars",
            ['customer_id' => $id, 'type' => 'registration']
        );

        // After registering, the Visitor is logged in and becomes a Customer.
        Session::regenerate();
        Session::set('customer_id', $id);
        Session::flash('success', 'Your account is ready. We sent a confirmation email.');
        $this->redirect(Session::get('draft') ? '/book' : '/');
    }

    public function resend(): void
    {
        $pending = Session::get('pending_registration');
        if (!$pending) {
            $this->redirect('/register');
        }
        $sent = (new OtpService())->send($pending['mobile'], 'register');
        Session::flash($sent['ok'] ? 'info' : 'error', $sent['ok'] ? 'A new code was sent.' : $sent['message']);
        $this->redirect('/register/verify');
    }
}
