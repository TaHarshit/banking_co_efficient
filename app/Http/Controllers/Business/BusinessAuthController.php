<?php

namespace App\Http\Controllers\Business;

use App\Classes\Business\BusinessCls;
use App\Http\Controllers\Controller;
use App\Repositories\Admin\BusinessRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;

class BusinessAuthController extends Controller
{
    protected $BusinessCls;

    protected $BusinessRep;

    public function __construct(BusinessCls $BusinessCls, BusinessRepository $BusinessRep)
    {
        $this->BusinessCls = $BusinessCls;
        $this->BusinessRep = $BusinessRep;
    }

    public function ShowPasswordSetupForm($token)
    {
        $business = $this->BusinessRep->GetBusinessByToken($token);

        if (! $business) {
            Session::flash('message', 'Invalid or expired password setup link');
            Session::flash('icon', 'error');

            return redirect()->route('business.login');
        }

        return view('business.setup-password', ['token' => $token, 'business' => $business]);
    }

    public function SetupPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'password' => 'required|min:12|confirmed',
        ]);

        $result = $this->BusinessCls->SetupPassword($request->token, $request->password);

        if ($result['success']) {
            Session::flash('message', 'Password set up successfully! You can now login.');
            Session::flash('icon', 'success');

            return redirect()->route('business.login');
        } else {
            Session::flash('message', $result['message']);
            Session::flash('icon', 'error');

            return back();
        }
    }

    public function ShowManagerPasswordSetupForm($token)
    {
        $hashedToken = hash('sha256', $token);
        $manager = \App\Models\BankManager::where('password_setup_token', $hashedToken)
            ->where('password_setup_expires_at', '>', now())
            ->first();

        if (! $manager) {
            Session::flash('message', 'Invalid or expired password setup link');
            Session::flash('icon', 'error');

            return redirect()->route('business.login');
        }

        return view('business.manager-setup-password', ['token' => $token, 'manager' => $manager]);
    }

    public function SetupManagerPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'password' => 'required|string|min:12|confirmed',
        ]);

        $hashedToken = hash('sha256', $request->token);
        $manager = \App\Models\BankManager::where('password_setup_token', $hashedToken)
            ->where('password_setup_expires_at', '>', now())
            ->first();

        if (! $manager) {
            Session::flash('message', 'Invalid or expired password setup link');
            Session::flash('icon', 'error');

            return redirect()->route('business.login');
        }

        $manager->password = \Illuminate\Support\Facades\Hash::make($request->password);
        $manager->clearPasswordSetupToken();

        Session::flash('message', 'Password set up successfully! You can now login.');
        Session::flash('icon', 'success');

        return redirect()->route('business.login');
    }

    public function ShowLoginForm()
    {
        syncRememberedBusinessSession();

        if (Auth::guard('business_manager')->check()) {
            return redirect()->route('business.skill-assessment.exam-results');
        }

        if (Auth::guard('business')->check()) {
            if (session('business_role') === 'manager') {
                return redirect()->route('business.skill-assessment.exam-results');
            }

            if (session('business_role') === 'admin') {
                return redirect()->route('business.dashboard');
            }
        }

        return view('business.login');
    }

    public function ShowForgotForm()
    {
        return view('business.forgot-password');
    }

    public function SendResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $business = $this->BusinessRep->GetBusinessByEmail(strtolower(trim((string) $request->email)));

        if ($business) {
            $token = $business->generatePasswordSetupToken();

            $reset_link = route('business.password.setup', ['token' => $token]);
            Mail::to($business->email)->send(new \App\Mail\UserForgotPasswordMail($business, $token, $reset_link));
        }

        Session::flash('message', 'If an account exists for that email, a password reset link has been sent.');
        Session::flash('icon', 'success');

        return redirect()->route('business.login');
    }

    public function Login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $remember = $request->boolean('remember_me');
        $result = $this->BusinessCls->Login($request->email, $request->password, $remember);

        if ($result['success']) {
            $request->session()->regenerate();

            if (isBusinessManagerSession()) {
                return redirect()->route('business.skill-assessment.exam-results');
            }

            return redirect()->route('business.dashboard');
        } else {
            Session::flash('message', $result['message']);
            Session::flash('icon', 'error');

            return back()->withInput($request->except('password'));
        }
    }

    public function Logout()
    {
        session()->forget(['business_role', 'manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);
        Auth::guard('business_manager')->logout();

        if (Session::has('admin_impersonate_id')) {
            $adminId = Session::pull('admin_impersonate_id');
            Auth::guard('business')->logout();
            Auth::guard('web')->loginUsingId($adminId);

            Session::flash('message', __('messages.switched_back_to_admin'));
            Session::flash('icon', 'success');

            return redirect()->route('managebusinesses');
        }

        Auth::guard('business')->logout();
        Session::flash('message', 'Logged out successfully');
        Session::flash('icon', 'success');

        return redirect()->route('business.login');
    }

    public function LeaveImpersonate()
    {
        session()->forget(['business_role', 'manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);
        Auth::guard('business_manager')->logout();

        if (Session::has('admin_impersonate_id')) {
            $adminId = Session::pull('admin_impersonate_id');
            Auth::guard('business')->logout();
            Auth::guard('web')->loginUsingId($adminId);

            Session::flash('message', __('messages.switched_back_to_admin'));
            Session::flash('icon', 'success');

            return redirect()->route('managebusinesses');
        }

        return redirect()->route('business.login');
    }
}
