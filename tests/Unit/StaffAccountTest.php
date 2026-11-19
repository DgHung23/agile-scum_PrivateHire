<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\StaffAccountService;

require_once dirname(__DIR__) . '/fixtures.php';

$valid = ['full_name' => 'Nina New', 'email' => 'nina.new@privatehire.test', 'password' => 'Password123', 'role' => 'control'];

return [
    'US-58 creates an account with each of the four roles, password hashed, with an audit entry' => function () use ($valid) {
        with_rollback(function () use ($valid) {
            foreach (['callcentre', 'control', 'driver', 'manager'] as $i => $role) {
                $r = StaffAccountService::create(['email' => "role$i@privatehire.test", 'role' => $role] + $valid, 1);
                assert_true($r['ok'], $role);
                $row = Database::one('SELECT * FROM staff_accounts WHERE staff_id = ?', [$r['staff_id']]);
                assert_same($role, $row['role']);
                assert_true(password_verify('Password123', $row['password_hash']), 'hashed');
                assert_true($row['password_hash'] !== 'Password123', 'not plain text');
                assert_same(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'staff_account_created' AND entity_id = ? AND actor_staff_id = 1", [$r['staff_id']]));
            }
        });
    },
    'US-58 refuses the Admin role, an unknown role, a duplicate email and a short password' => function () use ($valid) {
        with_rollback(function () use ($valid) {
            assert_true(isset(StaffAccountService::create(['role' => 'admin'] + $valid, 1)['errors']['role']), 'admin role');
            assert_true(isset(StaffAccountService::create(['role' => 'boss'] + $valid, 1)['errors']['role']), 'unknown role');
            assert_true(isset(StaffAccountService::create(['email' => 'control@privatehire.test'] + $valid, 1)['errors']['email']), 'duplicate');
            assert_true(isset(StaffAccountService::create(['password' => 'short'] + $valid, 1)['errors']['password']), 'short password');
            assert_same(0, (int) Database::value("SELECT COUNT(*) FROM staff_accounts WHERE email = 'nina.new@privatehire.test'"));
        });
    },
    'US-59 a Driver account cannot log in until it is linked to a driver profile' => function () use ($valid) {
        with_rollback(function () use ($valid) {
            $id = StaffAccountService::create(['role' => 'driver'] + $valid, 1)['staff_id'];
            $row = Database::one('SELECT * FROM staff_accounts WHERE staff_id = ?', [$id]);
            assert_true(StaffAccountService::loginRefusal($row) !== null, 'refused before the link');
            Database::query('UPDATE drivers SET full_name = full_name WHERE driver_id = 1');
            Database::query('DELETE FROM staff_accounts WHERE driver_id = 12');
            $link = StaffAccountService::linkDriver($id, 12, 1);
            assert_true($link['ok'], $link['message']);
            assert_same(null, StaffAccountService::loginRefusal(Database::one('SELECT * FROM staff_accounts WHERE staff_id = ?', [$id])));
            assert_same(1, (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'driver_linked' AND entity_id = ?", [$id]));
        });
    },
    'US-59 one driver profile links to only one account; only Driver accounts can be linked' => function () use ($valid) {
        with_rollback(function () use ($valid) {
            $driverAcc = StaffAccountService::create(['role' => 'driver'] + $valid, 1)['staff_id'];
            assert_false(StaffAccountService::linkDriver($driverAcc, 1, 1)['ok'], 'driver 1 already has an account');
            $other = StaffAccountService::create(['role' => 'manager', 'email' => 'm2@privatehire.test'] + $valid, 1)['staff_id'];
            Database::query('DELETE FROM staff_accounts WHERE driver_id = 12');
            assert_false(StaffAccountService::linkDriver($other, 12, 1)['ok'], 'not a Driver account');
            assert_true(StaffAccountService::linkDriver($driverAcc, 12, 1)['ok'], 'free profile');
            assert_false(StaffAccountService::linkDriver($driverAcc, 11, 1)['ok'], 'already linked');
        });
    },
    'M4 a locked account is refused at log-in' => function () {
        with_rollback(function () {
            $row = Database::one("SELECT * FROM staff_accounts WHERE email = 'control@privatehire.test'");
            assert_same(null, StaffAccountService::loginRefusal($row));
            assert_true(StaffAccountService::loginRefusal(['is_locked' => 1] + $row) !== null, 'locked');
        });
    },
];
