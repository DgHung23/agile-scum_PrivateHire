<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Validator;

/** US-55 Manage Vehicles (M1, M2): Control Centre adds and edits cabs. */
final class VehicleController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function index(): void
    {
        $vehicles = Database::all(
            'SELECT v.*, t.name AS type_name,
                    (SELECT GROUP_CONCAT(d.full_name ORDER BY FIELD(d.fixed_shift, "morning", "afternoon", "night") SEPARATOR ", ")
                       FROM drivers d WHERE d.fixed_vehicle_id = v.vehicle_id) AS drivers
               FROM vehicles v JOIN vehicle_types t ON t.type_code = v.type_code
              ORDER BY v.is_reserve, t.seats, v.registration_no'
        );
        $this->view('control/vehicles/index', ['title' => 'Vehicles', 'vehicles' => $vehicles]);
    }

    public function create(): void
    {
        $this->view('control/vehicles/form', ['title' => 'Add vehicle', 'vehicle' => null, 'types' => $this->types()]);
    }

    public function store(): void
    {
        $data = $this->validated(null, '/control/vehicles/new');
        $id = Database::insert('vehicles', $data);
        Audit::log('vehicle_created', 'vehicle', $id, null, $data);
        Session::flash('success', 'Vehicle ' . $data['registration_no'] . ' added.');
        $this->redirect('/control/vehicles');
    }

    public function edit(string $id): void
    {
        $vehicle = Database::one('SELECT * FROM vehicles WHERE vehicle_id = ?', [(int) $id]);
        if (!$vehicle) {
            $this->notFound();
            return;
        }
        $this->view('control/vehicles/form', ['title' => 'Edit vehicle', 'vehicle' => $vehicle, 'types' => $this->types()]);
    }

    public function update(string $id): void
    {
        $old = Database::one('SELECT * FROM vehicles WHERE vehicle_id = ?', [(int) $id]);
        if (!$old) {
            $this->notFound();
            return;
        }
        $data = $this->validated((int) $id, "/control/vehicles/$id/edit");
        Database::update('vehicles', $data, 'vehicle_id = ?', [(int) $id]);
        Audit::log('vehicle_updated', 'vehicle', (int) $id, null, ['before' => array_intersect_key($old, $data), 'after' => $data]);
        $msg = 'Vehicle ' . $data['registration_no'] . ' saved.';
        if ($old['status'] === 'active' && $data['status'] === 'maintenance') {
            // M2: the cab is no longer offered; its drivers need the reserve cab.
            $msg .= ' It is now in Maintenance and will not be offered for new trips.';
        }
        Session::flash('success', $msg);
        $this->redirect('/control/vehicles');
    }

    private function validated(?int $id, string $back): array
    {
        $in = $_POST;
        $v = (new Validator($in))
            ->required('registration_no', 'Registration')
            ->required('make', 'Make')
            ->required('model', 'Model')
            ->required('colour', 'Colour');
        $reg = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($in['registration_no'] ?? ''))));
        if ($reg !== '' && !preg_match('/^[A-Z0-9 ]{2,8}$/', $reg)) {
            $v->add('registration_no', 'Enter a UK registration, for example LD71 ABC.');
        }
        if ($reg !== '' && Database::value('SELECT vehicle_id FROM vehicles WHERE registration_no = ? AND vehicle_id <> ?', [$reg, $id ?? 0])) {
            $v->add('registration_no', 'Another vehicle already has this registration.');
        }
        if (!isset($this->types()[$in['type_code'] ?? ''])) {
            $v->add('type_code', 'Choose a type.');
        }
        if (!in_array($in['status'] ?? '', ['active', 'maintenance'], true)) {
            $v->add('status', 'Choose a status.');
        }
        if ($v->fails()) {
            $this->back($back, $v->errors(), $in);
        }
        return [
            'registration_no' => $reg,
            'make'            => trim($in['make']),
            'model'           => trim($in['model']),
            'colour'          => trim($in['colour']),
            'type_code'       => $in['type_code'],
            'status'          => $in['status'],
            'is_reserve'      => !empty($in['is_reserve']) ? 1 : 0,
        ];
    }

    private function types(): array
    {
        return array_column(Database::all('SELECT * FROM vehicle_types ORDER BY seats'), 'name', 'type_code');
    }
}
