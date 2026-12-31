<?php

namespace App\Http\Controllers\Business;

use App\Classes\Business\BusinessCls;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class BusinessDashboardController extends Controller
{
    protected $BusinessCls;

    public function __construct(BusinessCls $BusinessCls)
    {
        $this->BusinessCls = $BusinessCls;
    }

    public function Dashboard(Request $request)
    {
        $business = Auth::guard('business')->user();

        // Get employee statistics
        $totalEmployees = $business->employees()->count();
        $recentEmployees = $business->employees()->latest()->take(5)->get();

        // Get user statistics
        $totalUsers = $business->users()->count();
        $activeUsers = $business->users()->whereIn('status', [1, '1', 'active'])->count();
        $pendingUsers = $business->users()->whereIn('status', [2, '2', 'pending'])->count();
        $recentUsers = $business->users()->latest()->take(5)->get();

        // Dynamic seat values from business subscription & quota
        $totalSeats = (int) ($business->user_quota ?? 0);
        $usedSeats = $business->getUsedQuota();
        $seatsRemaining = $business->getRemainingQuota();
        $isSubscriptionActive = $business->isSubscriptionActive();
        $subscriptionStatusText = $business->getSubscriptionStatusText();
        $plan = $business->plan;

        // Get exam templates and exam types for this business dashboard
        $selected_exam_type = $request->query('exam_type');
        $exam_template_id = $request->query('exam_template_id');

        // Load templates relevant to this business: templates that belong to this business OR global templates (business_id NULL)
        $all_templates = \App\Models\SkillAssessmentExamTemplate::where(function ($q) use ($business) {
            $q->where('business_id', $business->id)
                ->orWhereNull('business_id');
        })
            ->where('is_active', true)
            ->orderBy('title')
            ->get();

        // Determine available exam types for this business (global templates vs business-specific templates)
        $has_global = \App\Models\SkillAssessmentExamTemplate::whereNull('business_id')->where('is_active', true)->exists();
        $has_business_for_this = \App\Models\SkillAssessmentExamTemplate::where('business_id', $business->id)->where('is_active', true)->exists();

        $exam_types = [];
        if ($has_global) {
            $exam_types['global'] = __('messages.global_exams') ?? 'Global Exams';
        }
        if ($has_business_for_this) {
            $exam_types['business'] = __('messages.business_exams') ?? 'Business Exams';
        }

        // Filter exam templates by selected type: global => business_id NULL, business => only templates for this business
        $exam_templates = $all_templates->filter(function ($t) use ($selected_exam_type, $business) {
            if (! $selected_exam_type) {
                return true;
            }
            if ($selected_exam_type === 'global') {
                return ! $t->business_id;
            }

            return $t->business_id == $business->id;
        })->pluck('title', 'id')->toArray();

        // Scope exam stats to assigned users when logged in as a Bank Manager
        $assignedUserIds = null;
        if (session('business_role') === 'manager') {
            $manager = session('manager_id')
                ? \App\Models\BankManager::where('business_id', $business->id)->find((int) session('manager_id'))
                : null;
            $assignedUserIds = $manager ? $manager->assignedUserIds() : [];
        }

        // Get exam stats with business and type/template filters
        $exam_stats = \App\Models\SkillAssessmentExam::getPercentageStats($business->id, $exam_template_id, $selected_exam_type, $assignedUserIds);

        return view('business.dashboard', [
            'business' => $business,
            'page_name' => 'Dashboard',
            'totalEmployees' => $totalEmployees,
            'recentEmployees' => $recentEmployees,
            'totalUsers' => $totalUsers,
            'activeUsers' => $activeUsers,
            'pendingUsers' => $pendingUsers,
            'recentUsers' => $recentUsers,
            'totalSeats' => $totalSeats,
            'usedSeats' => $usedSeats,
            'seatsRemaining' => $seatsRemaining,
            'isSubscriptionActive' => $isSubscriptionActive,
            'subscriptionStatusText' => $subscriptionStatusText,
            'plan' => $plan,
            'exam_stats' => $exam_stats,
            'exam_templates' => $exam_templates,
            'exam_types' => $exam_types,
            'selected_exam_template' => $exam_template_id,
            'selected_exam_type' => $selected_exam_type,
        ]);
    }

    public function Profile()
    {
        $business = Auth::guard('business')->user();

        return view('business.profile', ['business' => $business, 'page_name' => 'Profile']);
    }

    public function UpdateProfile(Request $request)
    {
        $request->validate([
            'name' => 'required|max:255',
            'contact_email' => 'nullable|email|max:255',
            'logo' => $request->hasFile('logo') ? 'image|mimes:jpg,jpeg,png|dimensions:width=200,height=200|max:2048' : '',
            'address' => 'nullable|max:1000',
        ], [
            'logo.dimensions' => __('messages.logo_dimensions'),
        ]);

        $business = Auth::guard('business')->user();
        $logo = $request->file('logo');

        $result = $this->BusinessCls->UpdateProfile(
            $business->id,
            $request->name,
            $logo,
            $request->address,
            $request->contact_email
        );

        if ($result['success']) {
            logBusinessActivity('Profile', 'Update', $business->id, "Updated bank profile details (Name: {$request->name})", ['name' => $request->name, 'address' => $request->address, 'contact_email' => $request->contact_email], $business->id);
            Session::flash('message', $result['message']);
            Session::flash('icon', 'success');
        } else {
            Session::flash('message', $result['message']);
            Session::flash('icon', 'error');
        }

        return redirect()->route('business.profile');

    }
}
