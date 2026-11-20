<?php
declare(strict_types=1);

namespace App\Controllers\Driver;

use App\Core\Auth;
use App\Core\Session;
use App\Services\IncidentService;

/** US-34 Report Incident: the driver's only way to drop an assigned trip (H5, H10). */
final class IncidentController extends TripController
{
    public function form(string $id): void
    {
        $trip = $this->ownTrip((int) $id);
        if (!in_array($trip['status'], IncidentService::OPEN_STATUSES, true)) {
            Session::flash('error', 'This trip is finished, so there is nothing to report.');
            $this->redirect("/driver/trips/$id");
        }
        $groups = [];
        foreach (IncidentService::groupsFor($trip['status']) as $g) {
            $groups[$g] = IncidentService::GROUPS[$g];
        }
        $this->view('driver/incident', ['title' => 'Report incident', 't' => $trip, 'groups' => $groups]);
    }

    public function report(string $id): void
    {
        $trip = $this->ownTrip((int) $id);
        $group = (string) $this->input('group', '');
        $r = IncidentService::report((int) Auth::staff()['driver_id'], (int) $trip['booking_id'], $group, (string) $this->input('reason', ''), Auth::staffId());
        if (!$r['ok']) {
            $this->back("/driver/trips/$id/incident", ['reason' => $r['message']], $_POST);
        }
        Session::flash('success', $r['message']);
        $this->redirect("/driver/trips/$id");
    }
}
