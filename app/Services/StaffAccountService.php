<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Validator;

/**
 * US-58 Create Staff Account and US-59 Link Driver Profile (M3, M4, N1).
 * Admin creates accounts with one of four roles and links each Driver account to the driver
 * profile that Control Centre created (US-56). Admin does no business work: the router gives
 * the Admin role only the screens of app/menus.php.
 */
final class StaffAccountService
{
    /** The roles the Admin can give (M3). The Admin account itself comes from the installation data. */
    public const ROLES = [
        'callcentre' => 'Call Centre Staff',
        'control'    => 'Control Centre',
        'driver'     => 'Driver',
        'manager'    => 'Manager',
    ];

    /** @return array{ok:bool, errors:array<string,string>, staff_id?:int} */
    public static function create(array $in, int $adminId): array
    {
        $v = (new Validator($in))
            ->required('full_name', 'Name')
            ->required('email', 'Email')->email('email')
            ->required('password', 'Password')->minLength('password', 8, 'Password');
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        if ($email !== '' && Database::value('SELECT staff_id FROM staff_accounts WHERE email = ?', [$email])) {
            $v->add('email', 'A staff account with this email already exists.');
        }
        $role = (string) ($in['role'] ?? '');
        if (!isset(self::ROLES[$role])) {
            $v->add('role', 'Choose one of the four roles.');
        }
        if ($v->fails()) {
            return ['ok' => false, 'errors' => $v->errors()];
        }
        $id = Database::insert('staff_accounts', [
            'full_name'     => trim((string) $in['full_name']),
            'email'         => $email,
            'password_hash' => password_hash((string) $in['password'], PASSWORD_DEFAULT),
            'role'          => $role,
            'created_by'    => $adminId,
            'created_at'    => Clock::sql(),
        ]);
        Audit::log('staff_account_created', 'staff_account', $id, null, ['email' => $email, 'role' => $role], $adminId);
        return ['ok' => true, 'errors' => [], 'staff_id' => $id];
    }

    /** All accounts with the linked driver profile, for the Admin list. */
    public static function all(): array
    {
        return Database::all(
            'SELECT s.*, d.full_name AS driver_name, d.licence_no
               FROM staff_accounts s LEFT JOIN drivers d ON d.driver_id = s.driver_id
              ORDER BY FIELD(s.role, "admin", "manager", "control", "callcentre", "driver"), s.full_name'
        );
    }

    /** Driver profiles that no account uses yet (one profile links to one account). */
    public static function unlinkedDrivers(): array
    {
        return Database::all('SELECT d.* FROM drivers d WHERE d.driver_id NOT IN (SELECT driver_id FROM staff_accounts WHERE driver_id IS NOT NULL) ORDER BY d.full_name');
    }

    /** @return array{ok:bool, message:string} */
    public static function linkDriver(int $staffId, int $driverId, int $adminId): array
    {
        return Database::transaction(function () use ($staffId, $driverId, $adminId) {
            $s = Database::one('SELECT * FROM staff_accounts WHERE staff_id = ? FOR UPDATE', [$staffId]);
            if (!$s || $s['role'] !== 'driver') {
                return ['ok' => false, 'message' => 'Only a Driver account can be linked to a driver profile.'];
            }
            if ($s['driver_id'] !== null) {
                return ['ok' => false, 'message' => 'This account is already linked to a driver profile.'];
            }
            $d = Database::one('SELECT * FROM drivers WHERE driver_id = ? FOR UPDATE', [$driverId]);
            if (!$d) {
                return ['ok' => false, 'message' => 'Choose a driver profile.'];
            }
            if (Database::value('SELECT staff_id FROM staff_accounts WHERE driver_id = ?', [$driverId])) {
                return ['ok' => false, 'message' => 'This driver profile is already linked to another account.'];
            }
            Database::update('staff_accounts', ['driver_id' => $driverId], 'staff_id = ?', [$staffId]);
            Audit::log('driver_linked', 'staff_account', $staffId, null, ['driver_id' => $driverId, 'licence_no' => $d['licence_no']], $adminId);
            return ['ok' => true, 'message' => $s['full_name'] . ' is now linked to ' . $d['full_name'] . '.'];
        });
    }

    /** Why this account may not log in yet, or null (M3, M4). */
    public static function loginRefusal(array $staff): ?string
    {
        if ($staff['is_locked']) {
            return 'This account is locked. Please contact the Admin.';
        }
        if ($staff['role'] === 'driver' && $staff['driver_id'] === null) {
            return 'This Driver account is not linked to a driver profile yet. Please contact the Admin.';
        }
        return null;
    }
}
