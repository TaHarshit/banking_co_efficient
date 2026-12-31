<?php

namespace App\Http\Controllers\Admin;

use App\Classes\Admin\UserCls;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\CaseStudyQuestion;
use App\Models\ContactUs;
use App\Models\Question;
use App\Models\SkillAssessmentQuestion;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    protected $UserCls;

    public function __construct(UserCls $UserCls)
    {
        $this->UserCls = $UserCls;
    }

    public function index()
    {

        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('index', ['page_name' => 'Login']);
    }

    public function dashboard(Request $request)
    {
        $user_count = $this->UserCls->GetUsers()->count();
        $admin_count = $this->UserCls->GetAdmins()->count();

        $business_count = Business::count();
        $contact_count = ContactUs::count();
        $personalized_question_count = Question::whereNull('business_id')->count();
        $exam_question_count = SkillAssessmentQuestion::count();
        $case_study_question_count = CaseStudyQuestion::count();

        $recent_businesses = Business::withCount('users')->orderBy('id', 'desc')->take(5)->get();
        $recent_contacts = ContactUs::orderBy('id', 'desc')->take(5)->get();

        // Filter for latest users joined (7, 15, 30, 60 days)
        $user_days = (string) $request->query('user_days', '30');
        if (! in_array($user_days, ['7', '15', '30', '60'], true)) {
            $user_days = '30';
        }

        $startDate = Carbon::now()->subDays((int) $user_days)->startOfDay();
        $latest_users = User::with('business')
            ->where('created_at', '>=', $startDate)
            ->orderBy('created_at', 'desc')
            ->get();
        $businesses_by_email = Business::all()->keyBy(fn ($b) => strtolower(trim($b->email)));

        // Handle AJAX request for dynamic filter updates without full page reload
        if ($request->ajax() || $request->wantsJson() || $request->has('ajax')) {
            $html = view('partials.dashboard_latest_users_table', compact('latest_users', 'businesses_by_email'))->render();

            return response()->json([
                'success' => true,
                'count' => $latest_users->count(),
                'html' => $html,
            ]);
        }

        // Get exam templates and exam types for filter dropdowns
        $selected_exam_type = $request->query('exam_type');
        $exam_template_id = $request->query('exam_template_id');

        // Load all active templates (we'll filter client-side/server-side by selected type)
        $all_templates = \App\Models\SkillAssessmentExamTemplate::where('is_active', true)
            ->orderBy('title')
            ->get();

        // Build exam type options: 'global' (templates with NULL business_id) and 'business' (templates with a business_id)
        $has_global = \App\Models\SkillAssessmentExamTemplate::whereNull('business_id')->where('is_active', true)->exists();
        $has_business = \App\Models\SkillAssessmentExamTemplate::whereNotNull('business_id')->where('is_active', true)->exists();

        $exam_types = [];
        if ($has_global) {
            $exam_types['global'] = __('messages.global_exams') ?? 'Global Exams';
        }
        if ($has_business) {
            $exam_types['business'] = __('messages.business_exams') ?? 'Business Exams';
        }

        // Filter exam templates by selected exam type (if any). 'global' => business_id NULL, 'business' => has business_id
        $exam_templates = $all_templates->filter(function ($t) use ($selected_exam_type) {
            if (! $selected_exam_type) {
                return true;
            }
            if ($selected_exam_type === 'global') {
                return ! $t->business_id;
            }

            return (bool) $t->business_id;
        })->pluck('title', 'id')->toArray();

        // Get exam stats applying both template and type filters
        $exam_stats = \App\Models\SkillAssessmentExam::getPercentageStats(null, $exam_template_id, $selected_exam_type);

        return view('dashboard', [
            'page_name' => 'Dashboard',
            'user_count' => $user_count,
            'admin_count' => $admin_count,
            'business_count' => $business_count,
            'contact_count' => $contact_count,
            'personalized_question_count' => $personalized_question_count,
            'exam_question_count' => $exam_question_count,
            'case_study_question_count' => $case_study_question_count,
            'recent_businesses' => $recent_businesses,
            'recent_contacts' => $recent_contacts,
            'latest_users' => $latest_users,
            'businesses_by_email' => $businesses_by_email,
            'user_days' => $user_days,
            'exam_stats' => $exam_stats,
            'exam_templates' => $exam_templates,
            'exam_types' => $exam_types,
            'selected_exam_template' => $exam_template_id,
            'selected_exam_type' => $selected_exam_type,
        ]);
    }

    public function Signin(Request $request)
    {
        $validatedData = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        return $this->UserCls->Signin($request);
    }

    public function logout(Request $request)
    {
        session()->forget(['mfa_verified_admin', 'mfa_pending_secret_admin']);
        auth()->guard('web')->logout();

        return redirect()->route('login');
    }

    public function EditProfile(Request $request)
    {
        $data = $this->UserCls->GetUser(Auth::user()->id);

        return view('users.editprofile', ['data' => $data, 'page_name' => 'Settings']);
    }

    public function updateProfile(Request $request)
    {
        $userId = Auth::id();

        $validatedData = $request->validate([
            'name' => 'required|max:100',
            'surname' => 'required|max:100',
            'username' => 'nullable|max:100|unique:users,username,'.$userId.',id',
            'phone_no' => 'nullable|max:20',
            'email' => 'required|email|max:255|unique:users,email,'.$userId.',id',
            'password' => 'nullable|string|min:12|max:255',
            'profile_image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'job_title' => 'nullable|max:255',
            'institution' => 'nullable|max:255',
            'department' => 'nullable|max:255',
            'year_of_experience' => 'nullable|max:255',
        ]);
        $image = $request->file('profile_image');

        return $this->UserCls->updateProfile($request, $image, $userId);
    }

    public function ManageUsers(Request $request)
    {
        $filter = $request->query('company', '');
        $users = $this->UserCls->GetUsers($filter);
        $businesses = Business::where('status', 1)->get();
        $businesses_by_email = Business::all()->keyBy(fn ($b) => strtolower(trim($b->email)));

        return view('users.manage', [
            'users' => $users,
            'page_name' => 'Users',
            'businesses' => $businesses,
            'businesses_by_email' => $businesses_by_email,
            'current_filter' => $filter,
        ]);
    }

    public function ExportUsers(Request $request)
    {
        $filter = $request->query('company', '');

        return $this->UserCls->ExportUsers($filter);
    }

    public function CreateUser()
    {
        $businesses = Business::where('status', 1)->get();

        return view('users.addedit', compact('businesses'));
    }

    public function UpdateUser($id)
    {
        $data = $this->UserCls->GetUser($id);
        $businesses = Business::where('status', 1)->get();

        return view('users.addedit', compact('data', 'businesses'));
    }

    public function DeleteUser($id)
    {
        return $this->UserCls->DeleteUser($id);
    }

    public function StoreUser(Request $request)
    {
        $validatedData = $request->validate([
            'name' => 'required|max:100',
            'surname' => 'required|max:100',
            'username' => 'nullable|max:100|unique:users,username'.($request->id ? ",$request->id,id" : ''),
            'phone_no' => 'nullable|max:20',
            'email' => 'required|email|max:255|unique:users,email'.($request->id ? ",$request->id,id" : ',NULL,id'),
            'user_type' => 'nullable|in:1,2',
            'job_title' => 'nullable|max:255',
            'institution' => 'nullable|max:255',
            'department' => 'nullable|max:255',
            'year_of_experience' => 'nullable|max:255',
            'business_id' => 'nullable|exists:businesses,id',
            'status' => 'required|in:0,1',
        ]);

        // Administrators must never set user passwords directly; new users receive a random temporary password + reset link.
        $password = ($request->id <= 0) ? \Illuminate\Support\Str::random(24) : null;

        return $this->UserCls->StoreUser(
            $request->name,
            $request->surname,
            $request->email,
            $password,
            $request->phone_no,
            $request->status,
            $request->id,
            $request->username,
            $request->job_title,
            $request->institution,
            $request->department,
            $request->year_of_experience,
            $request->business_id,
            $request->input('user_type', 2)
        );
    }

    public function SendResetLink($id)
    {
        $user = \App\Models\User::findOrFail($id);
        $token = \Illuminate\Support\Facades\Password::createToken($user);
        $resetLink = route('password.reset', ['token' => $token]);

        try {
            \Illuminate\Support\Facades\Mail::to($user->email)->send(
                new \App\Mail\UserForgotPasswordMail($user, $token, $resetLink)
            );
            logAdminActivity('User', 'SendResetLink', $user->id, "Sent password reset link to {$user->email}");
            \Illuminate\Support\Facades\Session::flash('message', __('messages.password_reset_link_sent') ?? 'Password reset link sent to the user.');
            \Illuminate\Support\Facades\Session::flash('icon', 'success');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send user reset link: '.$e->getMessage());
            \Illuminate\Support\Facades\Session::flash('message', __('messages.something_went_wrong') ?? 'Failed to send password reset link.');
            \Illuminate\Support\Facades\Session::flash('icon', 'error');
        }

        return redirect()->route('updateuser', ['id' => $user->id]);
    }

    public function ResetMfa($id)
    {
        $user = \App\Models\User::findOrFail($id);
        $user->mfa_secret = null;
        $user->mfa_enabled_at = null;
        $user->save();

        logAdminActivity('User', 'ResetMFA', $user->id, "Reset MFA for {$user->email}");
        \Illuminate\Support\Facades\Session::flash('message', __('messages.mfa_reset_admin_success'));
        \Illuminate\Support\Facades\Session::flash('icon', 'success');

        return redirect()->route('updateuser', ['id' => $user->id]);
    }

    public function BulkAction(Request $request)
    {
        $request->validate([
            'action' => 'required|in:delete,assign_company,change_status',
            'user_ids' => 'required',
            'business_id' => 'nullable|exists:businesses,id',
            'status' => 'nullable|in:0,1',
        ]);

        $userIds = $request->user_ids;
        if (is_string($userIds)) {
            $decoded = json_decode($userIds, true);
            $userIds = is_array($decoded) ? $decoded : array_filter(explode(',', $userIds));
        }

        return $this->UserCls->BulkAction($request->action, (array) $userIds, $request->business_id, $request->status);
    }

    public function ChangeStatus(Request $request)
    {
        return $this->UserCls->ChangeStatus($request->id, $request->status);
    }

    public function Error404()
    {
        return view('error.404');
    }
}
