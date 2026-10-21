<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\Customer;
use App\Services\LoginThrottle;

/** US-02 Log In (A4, A5, C7, N1). */
final class LoginController extends Controller
{
    private const WRONG = 'Email/mobile or password is incorrect.';

    public function form(): void
    {
        $this->view('customer/login', ['title' => 'Log in']);
    }

    public function submit(): void
    {
        $login = (string) $this->input('login', '');
        $password = (string) ($_POST['password'] ?? '');
        if ($login === '' || $password === '') {
            $this->back('/login', ['login' => 'Enter your email or mobile number and your password.'], $_POST);
        }

        $c = Customer::findByLogin($login);
        if ($c && LoginThrottle::isLocked($c)) {
            $this->back('/login', ['login' => 'Too many wrong attempts. Your account is locked for ' . LoginThrottle::LOCK_MINUTES . ' minutes.'], $_POST);
        }
        // The same message whether the account or the password is wrong (US-02).
        if (!$c || !Customer::isActive($c) || !password_verify($password, $c['password_hash'])) {
            if ($c && Customer::isActive($c) && LoginThrottle::fail('customers', 'customer_id', (int) $c['customer_id'])) {
                $this->back('/login', ['login' => 'Too many wrong attempts. Your account is locked for ' . LoginThrottle::LOCK_MINUTES . ' minutes.'], $_POST);
            }
            $this->back('/login', ['login' => self::WRONG], $_POST);
        }

        LoginThrottle::succeed('customers', 'customer_id', (int) $c['customer_id']);
        Session::regenerate();
        Session::forget('staff');
        Session::set('customer_id', (int) $c['customer_id']);

        // C7: a Visitor who logs in at the confirm step keeps the journey already entered.
        $intended = Session::get('_intended');
        Session::forget('_intended');
        if ($intended) {
            $base = base_path();
            $this->redirect($base !== '' && str_starts_with($intended, $base) ? substr($intended, strlen($base)) : $intended);
        }
        $this->redirect(Session::get('draft') ? '/book' : '/');
    }

    public function logout(): void
    {
        Session::forget('customer_id');
        Session::forget('draft');
        Session::regenerate();
        Session::flash('success', 'You have logged out.');
        $this->redirect('/');
    }
}
