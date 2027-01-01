<?php

namespace App\Http\Controllers\Admin;

use App\Classes\Admin\BusinessCls;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class BusinessController extends Controller
{
    protected $BusinessCls;

    public function __construct(BusinessCls $BusinessCls)
    {
        $this->BusinessCls = $BusinessCls;
    }

    public function ManageBusinesses()
    {
        $businesses = $this->BusinessCls->GetBusinesses();

        return view('businesses.manage', ['businesses' => $businesses, 'page_name' => 'Businesses']);
    }

    public function CreateBusiness()
    {
        $plans = \App\Models\Plans::where('status', 1)->get();

        return view('businesses.addedit', ['plans' => $plans, 'page_name' => 'Add Business']);
    }

    public function UpdateBusiness($id)
    {
        $data = $this->BusinessCls->GetBusiness($id);
        $plans = \App\Models\Plans::where('status', 1)->get();

        return view('businesses.addedit', ['data' => $data, 'plans' => $plans, 'page_name' => 'Edit Business']);
    }

    public function DeleteBusiness($id)
    {
        return $this->BusinessCls->DeleteBusiness($id);
    }

    public function StoreBusiness(Request $request)
    {
        $validatedData = $request->validate([
            'name' => 'required|max:255',
            'email' => 'required|email|max:255|unique:businesses,email'.($request->id ? ",$request->id,id" : ',NULL,id'),
            'contact_email' => 'nullable|email|max:255',
            'logo' => $request->hasFile('logo') ? 'image|mimes:jpg,jpeg,png|dimensions:width=200,height=200|max:2048' : '',
            'address' => 'nullable|max:1000',
            'plan_id' => 'nullable|exists:plans,id',
            'subscription_start_date' => 'nullable|date',
            'subscription_end_date' => 'nullable|date|after_or_equal:subscription_start_date',
            'user_quota' => 'nullable|integer|min:0',
            'analyses_quota' => 'nullable|integer|min:0',
            'questions_quota' => 'nullable|integer|min:0',
            'recharge_analyses_total' => 'nullable|integer|min:0',
            'recharge_questions_total' => 'nullable|integer|min:0',
            'is_pilot' => 'nullable|boolean',
            'reset_usage' => 'nullable|boolean',
            'payment_mode' => 'nullable|string|max:50',
            'payment_notes' => 'nullable|string|max:2000',
        ], [
            'logo.dimensions' => 'The logo must be exactly 200x200 pixels.',
        ]);

        $logo = $request->file('logo');
        $subscriptionData = [
            'plan_id' => $request->plan_id,
            'subscription_start_date' => $request->subscription_start_date,
            'subscription_end_date' => $request->subscription_end_date,
            'user_quota' => $request->user_quota,
            'analyses_quota' => $request->analyses_quota,
            'questions_quota' => $request->questions_quota,
            'recharge_analyses_total' => $request->recharge_analyses_total,
            'recharge_questions_total' => $request->recharge_questions_total,
            'is_pilot' => $request->boolean('is_pilot'),
            'reset_usage' => $request->boolean('reset_usage'),
            'payment_mode' => $request->payment_mode ?? 'cash',
            'payment_notes' => $request->payment_notes,
        ];

        return $this->BusinessCls->StoreBusiness(
            $request->name,
            $request->email,
            $logo,
            $request->address,
            $request->status ?? 1,
            $request->id ?? 0,
            $subscriptionData,
            $request->contact_email
        );
    }

    public function ChangeStatus(Request $request)
    {
        return $this->BusinessCls->ChangeStatus($request->id, $request->status);
    }

    public function ResendInvitation($id)
    {
        return $this->BusinessCls->ResendInvitation($id);
    }

    public function LoginAsBusiness($id)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $business = Business::find($id);
        if (! $business) {
            Session::flash('message', __('messages.something_went_wrong'));
            Session::flash('icon', 'error');

            return redirect()->route('managebusinesses');
        }

        if ($business->status != 1) {
            Session::flash('message', __('messages.bank_inactive_cannot_login'));
            Session::flash('icon', 'warning');

            return redirect()->route('managebusinesses');
        }

        // Clear any prior manager session state and store admin impersonation + explicit admin role
        Auth::guard('business_manager')->logout();
        session()->forget(['manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);
        session()->put('admin_impersonate_id', Auth::id());
        session()->put('business_role', 'admin');

        // Login as business
        Auth::guard('business')->login($business);

        Session::flash('message', __('messages.logged_in_as_bank', ['name' => $business->name]));
        Session::flash('icon', 'success');

        return redirect()->route('business.dashboard');
    }
}
