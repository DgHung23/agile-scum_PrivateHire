<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Audit;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;
use App\Services\ShiftCalendar;

/** US-56 Manage Drivers (M1, M2, H11): Control Centre adds and edits drivers. */
final class DriverController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function index(): void
    {
        $drivers = Database::all(
            'SELECT d.*, v.registration_no, v.type_code, v.status AS vehicle_status
               FROM drivers d LEFT JOIN vehicles v ON v.vehicle_id = d.fixed_vehicle_id
              ORDER BY d.status, FIELD(d.fixed_shift, "morning", "afternoon", "night"), d.full_name'
        );
        $this->view('control/drivers/index', ['title' => 'Drivers', 'drivers' => $drivers, 'now' => Clock::now()]);
    }

    public function create(): void
    {
        $this->view('control/drivers/form', ['title' => 'Add driver', 'driver' => null, 'vehicles' => $this->vehicles()]);
    }

    public function store(): void
    {
        $data = $this->validated(null, '/control/drivers/new');
        $id = Database::insert('drivers', $data + ['created_at' => Clock::sql()]);
        Audit::log('driver_created', 'driver', $id, null, $data);
        Session::flash('success', $data['full_name'] . ' added.');
        $this->redirect('/control/drivers');
    }

    public function edit(string $id): void
    {
        $driver = Database::one('SELECT * FROM drivers WHERE driver_id = ?', [(int) $id]);
        if (!$driver) {
            $this->notFound();
        }
        $this->view('control/drivers/form', ['title' => 'Edit driver', 'driver' => $driver, 'vehicles' => $this->vehicles()]);
    }

    public function update(string $id): void
    {
        $old = Database::one('SELECT * FROM drivers WHERE driver_id = ?', [(int) $id]);
        if (!$old) {
            $this->notFound();
        }
        $data = $this->validated((int) $id, "/control/drivers/$id/edit");
        Database::update('drivers', $data, 'driver_id = ?', [(int) $id]);
        Audit::log('driver_updated', 'driver', (int) $id, null, ['before' => array_intersect_key($old, $data), 'after' => $data]);
        $msg = $data['full_name'] . ' saved.';
        if ($old['status'] === 'working' && $data['status'] === 'stopped') {
            $msg .= ' The driver is Stopped and can no longer be assigned (M2).';
            $open = (int) Database::value(
                "SELECT COUNT(*) FROM bookings WHERE driver_id = ? AND status IN ('driver_assigned') AND pickup_at > ?",
                [(int) $id, Clock::sql()]
            );
            if ($open > 0) {
                $msg .= " $open upcoming trip(s) still have this driver: reassign them.";
            }
        }
        Session::flash('success', $msg);
        $this->redirect('/control/drivers');
    }

    private function validated(?int $id, string $back): array
    {
        $in = $_POST;
        $v = (new Validator($in))
            ->required('full_name', 'Name')
            ->required('licence_no', 'Licence number')
            ->required('phone', 'Phone')->mobile('phone');
        $licence = strtoupper(str_replace(' ', '', trim((string) ($in['licence_no'] ?? ''))));
        if ($licence !== '' && Database::value('SELECT driver_id FROM drivers WHERE licence_no = ? AND driver_id <> ?', [$licence, $id ?? 0])) {
            $v->add('licence_no', 'Another driver already has this licence number.');
        }
        if (!in_array($in['status'] ?? '', ['working', 'stopped'], true)) {
            $v->add('status', 'Choose a status.');
        }
        $shift = $in['fixed_shift'] ?? '';
        if (!isset(ShiftCalendar::SHIFTS[$shift])) {
            $v->add('fixed_shift', 'Choose a shift.');
        }
        $day = (int) ($in['weekly_day_off'] ?? 0);
        if (!isset(ShiftCalendar::DAYS[$day])) {
            $v->add('weekly_day_off', 'Choose a day off.');
        }
        $vehicleId = (int) ($in['fixed_vehicle_id'] ?? 0) ?: null;
        if ($vehicleId !== null) {
            if (!Database::value('SELECT vehicle_id FROM vehicles WHERE vehicle_id = ?', [$vehicleId])) {
                $v->add('fixed_vehicle_id', 'Choose a cab.');
            } elseif (isset(ShiftCalendar::SHIFTS[$shift])) {
                // H11: a cab is shared by at most three drivers, each on a different shift.
                $other = Database::one(
                    'SELECT full_name FROM drivers WHERE fixed_vehicle_id = ? AND fixed_shift = ? AND driver_id <> ?',
                    [$vehicleId, $shift, $id ?? 0]
                );
                if ($other) {
                    $v->add('fixed_vehicle_id', 'This cab already has a driver on that shift (' . $other['full_name'] . ').');
                }
            }
        }
        if ($v->fails()) {
            $this->back($back, $v->errors(), $in);
        }
        return [
            'full_name'        => trim($in['full_name']),
            'licence_no'       => $licence,
            'phone'            => Validator::normaliseMobile($in['phone']),
            'status'           => $in['status'],
            'fixed_shift'      => $shift,
            'fixed_vehicle_id' => $vehicleId,
            'weekly_day_off'   => $day,
            'has_opt_out'      => !empty($in['has_opt_out']) ? 1 : 0,
        ];
    }

    private function vehicles(): array
    {
        return Database::all('SELECT v.vehicle_id, v.registration_no, v.make, v.model, v.status, t.name AS type_name FROM vehicles v JOIN vehicle_types t ON t.type_code = v.type_code ORDER BY t.seats, v.registration_no');
    }
}
