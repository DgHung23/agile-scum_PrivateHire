<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Controller;
use App\Services\IncidentService;

/** US-34: Control Centre sees every incident a driver reports, with the number of reports per driver (H10). */
final class IncidentController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function index(): void
    {
        $this->view('control/incidents', [
            'title'     => 'Incidents',
            'incidents' => IncidentService::open(),
            'counts'    => IncidentService::countsByDriver(),
        ]);
    }
}
