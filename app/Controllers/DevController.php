<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Core\Settings;

/**
 * Dev tools for the prototype and the demo: simulated inbox (email, SMS, OTP codes) and the
 * simulated clock. Switched off when config dev_tools is false.
 */
final class DevController extends Controller
{
    public function __construct()
    {
        if (!config('dev_tools')) {
            $this->notFound();
        }
    }

    public function index(): void
    {
        $recipient = (string) $this->input('to', '');
        $sql = 'SELECT * FROM notifications';
        $params = [];
        if ($recipient !== '') {
            $sql .= ' WHERE recipient LIKE ?';
            $params[] = '%' . $recipient . '%';
        }
        $sql .= ' ORDER BY notification_id DESC LIMIT 60';

        $this->view('dev/index', [
            'title'     => 'Dev tools',
            'messages'  => Database::all($sql, $params),
            'recipient' => $recipient,
            'now'       => Clock::now(),
            'offset'    => Clock::offsetMinutes(),
        ]);
    }

    public function setClock(): void
    {
        $mode = $this->input('mode');
        if ($mode === 'reset') {
            Settings::forget('clock_offset_minutes');
            Session::flash('success', 'Clock is back to real time.');
        } elseif ($mode === 'add') {
            $minutes = (int) $this->input('minutes', 0);
            Settings::set('clock_offset_minutes', (string) (Clock::offsetMinutes() + $minutes));
            Session::flash('success', "Clock moved by $minutes minutes.");
        } elseif ($mode === 'set') {
            $target = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('at'));
            if ($target) {
                $diff = (int) round(($target->getTimestamp() - time()) / 60);
                Settings::set('clock_offset_minutes', (string) $diff);
                Session::flash('success', 'Clock set to ' . $target->format('D j M Y H:i') . '.');
            }
        }
        $this->redirect('/dev');
    }

    /** US-13: simulated flight tracking - the tester enters the real landing time (C6). */
    public function setLanding(): void
    {
        $at = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('landed_at'));
        if (!$at) {
            Session::flash('error', 'Enter the landing date and time.');
        } else {
            Session::flash('success', \App\Services\FlightService::setLanding((int) $this->input('booking_id'), $at));
        }
        $this->redirect('/dev');
    }
}
