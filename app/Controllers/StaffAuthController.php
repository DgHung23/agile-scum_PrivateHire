<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Services\LoginThrottle;
use App\Services\StaffAccountService;

/**
 * US-61 Log In to Staff App. One staff app for all roles; after log-in each role sees only its
 * own menu (app/menus.php) and the router refuses other roles' pages on the server (N5).
 */
final class StaffAuthController extends Controller
{
    protected string $layout = 'layouts/staff';

    public const ROLE_NAMES = [
        'callcentre' => 'Call Centre Staff',
        'control'    => 'Control Centre',
        'driver'     => 'Driver',
        'manager'    => 'Manager',
        'admin'      => 'Admin',
    ];

    public function form(): void
    {
        if (Auth::staff()) {
            $this->redirect('/staff');
        }
        $this->view('staff/login', ['title' => 'Staff log in']);
    }

    public function submit(): void
    {
        $email = strtolower((string) $this->input('email', ''));
        $password = (string) ($_POST['password'] ?? '');
        $wrong = ['email' => 'Email or password is incorrect.'];

        $s = Database::one('SELECT * FROM staff_accounts WHERE email = ?', [$email]);
        if ($s && $s['is_locked']) {
            // M4: an account locked by Admin cannot log in.
            $this->back('/staff/login', ['email' => StaffAccountService::loginRefusal($s)], $_POST);
        }
        if ($s && LoginThrottle::isLocked($s)) {
            $this->back('/staff/login', ['email' => 'Too many wrong attempts. The account is locked for ' . LoginThrottle::LOCK_MINUTES . ' minutes.'], $_POST);
        }
        if (!$s || !password_verify($password, $s['password_hash'])) {
            if ($s && LoginThrottle::fail('staff_accounts', 'staff_id', (int) $s['staff_id'])) {
                Audit::log('login_locked', 'staff_account', (int) $s['staff_id'], 'Five wrong passwords', [], (int) $s['staff_id']);
            }
            $this->back('/staff/login', $wrong, $_POST);
        }

        // M3: a Driver account is refused until Admin has linked it to a driver profile (US-59).
        if ($refusal = StaffAccountService::loginRefusal($s)) {
            $this->back('/staff/login', ['email' => $refusal], $_POST);
        }

        LoginThrottle::succeed('staff_accounts', 'staff_id', (int) $s['staff_id']);
        Database::query('UPDATE staff_accounts SET last_login_at = ? WHERE staff_id = ?', [Clock::sql(), $s['staff_id']]);
        Session::regenerate();
        Session::forget('customer_id');
        Session::set('staff', [
            'staff_id'  => (int) $s['staff_id'],
            'role'      => $s['role'],
            'full_name' => $s['full_name'],
            'driver_id' => $s['driver_id'] !== null ? (int) $s['driver_id'] : null,
        ]);
        Audit::log('login', 'staff_account', (int) $s['staff_id'], null, ['role' => $s['role']], (int) $s['staff_id']);
        $this->redirect('/staff');
    }

    /** Landing page: the first screen of the role's menu, or a welcome page. */
    public function home(): void
    {
        $staff = Auth::staff();
        $menus = require APP_PATH . '/menus.php';
        $items = $menus[$staff['role']] ?? [];
        if ($items) {
            $this->redirect($items[0][1]);
        }
        $this->view('staff/home', ['title' => 'Welcome', 'roleName' => self::ROLE_NAMES[$staff['role']] ?? $staff['role']],
            $staff['role'] === 'driver' ? 'layouts/driver' : 'layouts/staff');
    }

    public function logout(): void
    {
        if ($id = Auth::staffId()) {
            Audit::log('logout', 'staff_account', $id);
        }
        Session::forget('staff');
        Session::regenerate();
        Session::flash('success', 'You have logged out.');
        $this->redirect('/staff/login');
    }
}
