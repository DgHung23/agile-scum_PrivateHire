<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Services\StaffAccountService;

/** US-58 Create Staff Account and US-59 Link Driver Profile: the Admin's only screens (M3). */
final class StaffAccountController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function index(): void
    {
        $this->view('admin/staff/index', ['title' => 'Staff accounts', 'accounts' => StaffAccountService::all()]);
    }

    public function create(): void
    {
        $this->view('admin/staff/form', ['title' => 'Create staff account', 'roles' => StaffAccountService::ROLES]);
    }

    public function store(): void
    {
        $r = StaffAccountService::create($_POST, (int) Auth::staffId());
        if (!$r['ok']) {
            $this->back('/admin/staff/new', $r['errors'], $_POST);
        }
        if ($_POST['role'] === 'driver') {
            Session::flash('success', 'Driver account created. Link it to a driver profile before the driver can log in.');
            $this->redirect('/admin/staff/' . $r['staff_id'] . '/link');
        }
        Session::flash('success', 'Account created.');
        $this->redirect('/admin/staff');
    }

    public function linkForm(string $id): void
    {
        $this->view('admin/staff/link', ['title' => 'Link driver profile', 'account' => $this->driverAccount((int) $id), 'drivers' => StaffAccountService::unlinkedDrivers()]);
    }

    public function link(string $id): void
    {
        $account = $this->driverAccount((int) $id);
        $r = StaffAccountService::linkDriver((int) $account['staff_id'], (int) $this->input('driver_id', 0), (int) Auth::staffId());
        if (!$r['ok']) {
            $this->back('/admin/staff/' . $id . '/link', ['driver_id' => $r['message']], $_POST);
        }
        Session::flash('success', $r['message']);
        $this->redirect('/admin/staff');
    }

    private function driverAccount(int $id): array
    {
        $a = \App\Core\Database::one("SELECT * FROM staff_accounts WHERE staff_id = ? AND role = 'driver'", [$id]);
        if (!$a) {
            $this->notFound();
        }
        return $a;
    }
}
