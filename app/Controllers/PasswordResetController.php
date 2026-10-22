<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Adapters\Messenger;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Customer;
use App\Services\OtpService;

/**
 * US-63 Reset Password (A9, N1, N2). A reset link is emailed and expires after 30 minutes;
 * a customer without an email gets an OTP by SMS instead.
 */
final class PasswordResetController extends Controller
{
    public const LINK_MINUTES = 30;
    private const SENT = 'If an account matches, we have sent you instructions to reset your password.';
    private const EXPIRED = 'This link has expired or has already been used. Please ask for a new one.';

    public function forgotForm(): void
    {
        $this->view('customer/password_forgot', ['title' => 'Reset password']);
    }

    public function forgot(): void
    {
        $login = (string) $this->input('login', '');
        if ($login === '') {
            $this->back('/password/forgot', ['login' => 'Enter your email or mobile number.'], $_POST);
        }
        $c = Customer::findByLogin($login);
        if (!$c || !Customer::isActive($c)) {
            // The page never says whether an account exists.
            Session::flash('info', self::SENT);
            $this->redirect('/login');
        }

        if ($c['email']) {
            $token = bin2hex(random_bytes(32));
            Database::insert('auth_tokens', [
                'customer_id' => $c['customer_id'],
                'token_hash'  => hash('sha256', $token),
                'purpose'     => 'password_reset',
                'expires_at'  => Clock::now()->modify('+' . self::LINK_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
                'created_at'  => Clock::sql(),
            ]);
            $link = $this->absoluteUrl('/password/reset/' . $token);
            Messenger::email(
                $c['email'],
                'Reset your PrivateHire Cars password',
                "Hello {$c['full_name']},\n\nUse this link to choose a new password. It expires in " . self::LINK_MINUTES . " minutes and can be used once:\n$link\n\nIf you did not ask for this, you can ignore this email.",
                ['customer_id' => $c['customer_id'], 'type' => 'password_reset']
            );
            Session::flash('info', self::SENT);
            $this->redirect('/login');
        }

        // No email on the account: OTP by SMS (A9, N2).
        $sent = (new OtpService())->send($c['mobile'], 'password_reset', ['customer_id' => $c['customer_id']]);
        if (!$sent['ok']) {
            $this->back('/password/forgot', ['login' => $sent['message']], $_POST);
        }
        Session::set('reset_otp', ['customer_id' => (int) $c['customer_id'], 'mobile' => $c['mobile']]);
        Session::flash('info', 'We sent a 6-digit code to your mobile.');
        $this->redirect('/password/otp');
    }

    public function resetForm(string $token): void
    {
        if (!$this->findToken($token)) {
            $this->view('errors/message', ['title' => 'Link expired', 'message' => self::EXPIRED]);
            return;
        }
        $this->view('customer/password_reset', ['title' => 'Choose a new password', 'action' => '/password/reset/' . $token, 'otp' => false]);
    }

    public function reset(string $token): void
    {
        $row = $this->findToken($token);
        if (!$row) {
            $this->view('errors/message', ['title' => 'Link expired', 'message' => self::EXPIRED]);
            return;
        }
        $this->validatePassword('/password/reset/' . $token);
        Database::transaction(function () use ($row) {
            Database::query('UPDATE auth_tokens SET used_at = ? WHERE token_id = ?', [Clock::sql(), $row['token_id']]);
            $this->setPassword((int) $row['customer_id']);
        });
        Session::flash('success', 'Your password has been changed. Please log in.');
        $this->redirect('/login');
    }

    public function otpForm(): void
    {
        $pending = Session::get('reset_otp');
        if (!$pending) {
            $this->redirect('/password/forgot');
        }
        $this->view('customer/password_reset', ['title' => 'Choose a new password', 'action' => '/password/otp', 'otp' => true, 'mobile' => $pending['mobile']]);
    }

    public function otp(): void
    {
        $pending = Session::get('reset_otp');
        if (!$pending) {
            $this->redirect('/password/forgot');
        }
        $this->validatePassword('/password/otp');
        $result = (new OtpService())->verify($pending['mobile'], 'password_reset', (string) $this->input('code', ''));
        if (!$result['ok']) {
            $this->back('/password/otp', ['code' => $result['message']]);
        }
        $this->setPassword($pending['customer_id']);
        Session::forget('reset_otp');
        Session::flash('success', 'Your password has been changed. Please log in.');
        $this->redirect('/login');
    }

    private function validatePassword(string $back): void
    {
        $p = (string) ($_POST['password'] ?? '');
        $errors = [];
        if (strlen($p) < 8) {
            $errors['password'] = 'Password must have at least 8 characters.';
        } elseif ($p !== ($_POST['password_confirm'] ?? '')) {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }
        if ($errors) {
            $this->back($back, $errors, $_POST);
        }
    }

    private function setPassword(int $customerId): void
    {
        Database::query(
            'UPDATE customers SET password_hash = ?, failed_login_count = 0, locked_until = NULL WHERE customer_id = ?',
            [password_hash($_POST['password'], PASSWORD_DEFAULT), $customerId]
        );
    }

    private function findToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Database::one(
            "SELECT * FROM auth_tokens WHERE token_hash = ? AND purpose = 'password_reset' AND used_at IS NULL AND expires_at > ?",
            [hash('sha256', $token), Clock::sql()]
        );
    }

    private function absoluteUrl(string $path): string
    {
        $scheme = !empty($_SERVER['HTTPS']) ? 'https' : 'http';
        return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url($path);
    }
}
