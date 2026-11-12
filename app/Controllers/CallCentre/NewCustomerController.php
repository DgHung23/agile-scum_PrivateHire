<?php
declare(strict_types=1);

namespace App\Controllers\CallCentre;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Customer;
use App\Services\CallerVerification;
use App\Services\OtpService;

/**
 * US-06 Create Customer Profile (B3, B4, A3). Staff create a profile for a new caller; the
 * mobile number is proved with a code sent to it that the caller reads back (B4).
 */
final class NewCustomerController extends Controller
{
    protected string $layout = 'layouts/staff';
    private const PENDING = 'cc_new_profile';

    public function form(): void
    {
        $this->view('callcentre/new_customer', [
            'title'   => 'Create customer profile',
            'mobile'  => (string) $this->input('mobile', ''),
            'channel' => $this->input('channel', 'phone') === 'walk_in' ? 'walk_in' : 'phone',
        ]);
    }

    public function submit(): void
    {
        $in = $_POST;
        $v = (new Validator($in))
            ->required('full_name', 'Full name')
            ->required('mobile', 'Mobile number')->mobile('mobile')
            ->required('address_line', 'Address')
            ->required('postcode', 'Postcode');
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        if ($email !== '') {
            $v->email('email');
        }
        $mobile = Validator::normaliseMobile((string) ($in['mobile'] ?? ''));
        if (!$v->fails()) {
            // A3: one account per mobile number and per email.
            if (Customer::findByMobile($mobile)) {
                $v->add('mobile', 'This mobile number already has a profile. Search for it instead.');
            }
            if ($email !== '' && Customer::findByEmail($email)) {
                $v->add('email', 'This email is already used by another account.');
            }
        }
        if ($v->fails()) {
            $this->back('/callcentre/customers/new', $v->errors(), $in);
        }

        Session::set(self::PENDING, [
            'full_name'    => trim($in['full_name']),
            'mobile'       => $mobile,
            'email'        => $email !== '' ? $email : null,
            'address_line' => trim($in['address_line']),
            'postcode'     => strtoupper(trim($in['postcode'])),
            'channel'      => ($in['channel'] ?? '') === 'walk_in' ? 'walk_in' : 'phone',
        ]);
        $sent = (new OtpService())->send($mobile, 'new_profile');
        Session::flash($sent['ok'] ? 'info' : 'error', $sent['ok'] ? "A code was sent to $mobile. Ask the caller to read it back." : $sent['message']);
        $this->redirect('/callcentre/customers/new/verify');
    }

    public function verifyForm(): void
    {
        $p = Session::get(self::PENDING);
        if (!$p) {
            $this->redirect('/callcentre');
        }
        $this->view('callcentre/new_customer_verify', ['title' => 'Check the mobile number', 'p' => $p]);
    }

    public function verify(): void
    {
        $p = Session::get(self::PENDING);
        if (!$p) {
            $this->redirect('/callcentre');
        }
        $r = (new OtpService())->verify($p['mobile'], 'new_profile', (string) $this->input('code', ''));
        if (!$r['ok']) {
            // A wrong code does not create the profile.
            $this->back('/callcentre/customers/new/verify', ['code' => $r['message']]);
        }
        if (Customer::findByMobile($p['mobile']) || ($p['email'] && Customer::findByEmail($p['email']))) {
            Session::forget(self::PENDING);
            Session::flash('error', 'This mobile number or email was registered in the meantime. Search for the customer.');
            $this->redirect('/callcentre');
        }
        // B3: no password; the customer can activate the app later (B5).
        $id = Customer::create([
            'full_name'           => $p['full_name'],
            'mobile'              => $p['mobile'],
            'email'               => $p['email'],
            'address_line'        => $p['address_line'],
            'postcode'            => $p['postcode'],
            'created_channel'     => $p['channel'],
            'created_by_staff_id' => Auth::staffId(),
        ]);
        Audit::log('customer_created', 'customer', $id, null, ['channel' => $p['channel']]);
        Session::forget(self::PENDING);
        CallerVerification::open($id, $p['channel'], 'new profile');
        Session::flash('success', 'Profile created. Messages for phone and walk-in bookings go by SMS.');
        $this->redirect("/callcentre/customers/$id");
    }

    public function resend(): void
    {
        $p = Session::get(self::PENDING);
        if (!$p) {
            $this->redirect('/callcentre');
        }
        $sent = (new OtpService())->send($p['mobile'], 'new_profile');
        Session::flash($sent['ok'] ? 'info' : 'error', $sent['ok'] ? 'A new code was sent.' : $sent['message']);
        $this->redirect('/callcentre/customers/new/verify');
    }
}
