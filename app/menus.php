<?php
/**
 * Staff app menu for each role. Each role sees only its own screens (US-61, NFR-01);
 * the router checks the role again on the server for every page.
 * Format: role => [ [label, path], ... ]
 */
return [
    'callcentre' => [
        ['Identify caller', '/callcentre'],
    ],
    'control'    => [
        ['Dispatch queue', '/control/queue'],
        ['Live trips', '/control/live'],
        ['Reassign alerts', '/control/alerts'],
        ['Incidents', '/control/incidents'],
        ['Vehicles', '/control/vehicles'],
        ['Drivers', '/control/drivers'],
    ],
    'driver'     => [
        ['My trips', '/driver'],
    ],
    'manager'    => [],
    'admin'      => [
        ['Staff accounts', '/admin/staff'],
    ],
];
