<?php
declare(strict_types=1);

namespace App\Controllers\Control;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Session;
use App\Services\IncidentHandling;
use App\Services\IncidentService;

/** US-34: Control Centre sees every incident a driver reports, with the number of reports per driver (H10). */
final class IncidentController extends Controller
{
    protected string $layout = 'layouts/staff';

    public function index(): void
    {
        IncidentHandling::expireEvidence(Clock::now());
        $this->view('control/incidents', [
            'title'     => 'Incidents',
            'incidents' => IncidentService::open(),
            'counts'    => IncidentService::countsByDriver(),
        ]);
    }

    public function show(string $id): void
    {
        IncidentHandling::expireEvidence(Clock::now());
        $incident = $this->incident((int) $id);
        $this->view('control/incident', [
            'title'      => 'Incident ' . $incident['booking_ref'],
            'i'          => $incident,
            'candidates' => $incident['incident_group'] !== 'customer' && $incident['resolved_at'] === null ? IncidentHandling::candidates((int) $id) : [],
        ]);
    }

    /** Driver or vehicle incident: a replacement driver (and car) takes the trip. */
    public function replace(string $id): void
    {
        $this->incident((int) $id);
        $driverId = (int) $this->input('driver_id', 0);
        if (!$driverId) {
            $this->back("/control/incidents/$id", ['driver_id' => 'Choose a driver.']);
        }
        $r = IncidentHandling::replace((int) $id, $driverId, (int) Auth::staffId());
        Session::flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect($r['ok'] ? '/control/incidents' : "/control/incidents/$id");
    }

    /** Customer incident: end the trip; evidence is due in 48 hours. */
    public function close(string $id): void
    {
        $this->incident((int) $id);
        $r = IncidentHandling::closeCustomerIncident((int) $id, (int) Auth::staffId());
        Session::flash($r['ok'] ? 'success' : 'error', $r['message']);
        $this->redirect("/control/incidents/$id");
    }

    public function evidence(string $id): void
    {
        $this->incident((int) $id);
        $r = IncidentHandling::attachEvidence((int) $id, (string) $this->input('video_ref', ''), (int) Auth::staffId());
        if (!$r['ok']) {
            $this->back("/control/incidents/$id", ['video_ref' => $r['message']], $_POST);
        }
        Session::flash('success', $r['message']);
        $this->redirect("/control/incidents/$id");
    }

    private function incident(int $id): array
    {
        $i = IncidentHandling::find($id);
        if (!$i) {
            $this->notFound();
        }
        return $i;
    }
}
