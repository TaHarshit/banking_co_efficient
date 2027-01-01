<?php

namespace App\Http\Controllers\Business;

use App\Http\Controllers\Controller;
use App\Models\BankManager;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;

class BankManagerController extends Controller
{
    private function getBusinessId(): int
    {
        return (int) Auth::guard('business')->id();
    }

    /**
     * Display listing of bank managers
     */
    public function Index(Request $request)
    {
        $businessId = $this->getBusinessId();
        $business = Auth::guard('business')->user();

        $query = BankManager::where('business_id', $businessId)
            ->withCount(['assignedUsers' => function ($q) use ($businessId) {
                $q->where('users.business_id', $businessId);
            }])
            ->orderBy('created_at', 'desc');

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%");
            });
        }

        if ($request->filled('department')) {
            $query->where('department', $request->department);
        }

        $managers = $query->paginate(15)->appends($request->all());

        // Get distinct departments across employees and users of this bank for convenience
        $departments = Employee::where('business_id', $businessId)
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department')
            ->merge(
                User::where('business_id', $businessId)
                    ->whereNotNull('department')
                    ->where('department', '!=', '')
                    ->distinct()
                    ->pluck('department')
            )
            ->merge(
                BankManager::where('business_id', $businessId)
                    ->whereNotNull('department')
                    ->where('department', '!=', '')
                    ->distinct()
                    ->pluck('department')
            )
            ->unique()
            ->sort()
            ->values();

        return view('business.managers.manage', compact('managers', 'departments', 'business'));
    }

    /**
     * Store a new bank manager
     */
    public function Store(Request $request)
    {
        $businessId = $this->getBusinessId();

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:bank_managers,email',
            'phone' => 'nullable|string|max:50',
            'department' => 'nullable|string|max:255',
        ]);

        $manager = BankManager::create([
            'business_id' => $businessId,
            'name' => trim($request->name),
            'email' => strtolower(trim($request->email)),
            'password' => Hash::make(\Illuminate\Support\Str::random(24)),
            'phone' => $request->phone ? trim($request->phone) : null,
            'department' => $request->department ? trim($request->department) : null,
            'status' => 1,
        ]);

        $token = $manager->generatePasswordSetupToken();
        $setupLink = route('business.manager.password.setup', ['token' => $token]);

        try {
            \Illuminate\Support\Facades\Mail::to($manager->email)->send(
                new \App\Mail\UserForgotPasswordMail($manager, $token, $setupLink)
            );
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send manager invitation email: '.$e->getMessage());
        }

        logBusinessActivity('Managers', 'Create', $manager->id, "Created bank manager and sent invitation link: {$manager->name} ({$manager->email})", null, $businessId);

        Session::flash('message', __('messages.manager_created_invitation_sent') ?? 'Bank Manager created and invitation link sent.');
        Session::flash('icon', 'success');

        return redirect()->route('business.managers');
    }

    /**
     * Update an existing bank manager
     */
    public function Update(Request $request, $id)
    {
        $businessId = $this->getBusinessId();
        $manager = BankManager::where('business_id', $businessId)->findOrFail($id);

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => "required|email|max:255|unique:bank_managers,email,{$id},id",
            'phone' => 'nullable|string|max:50',
            'department' => 'nullable|string|max:255',
            'status' => 'nullable|in:0,1',
        ]);

        $manager->name = trim($request->name);
        $manager->email = strtolower(trim($request->email));
        $manager->phone = $request->phone ? trim($request->phone) : null;
        $manager->department = $request->department ? trim($request->department) : null;

        if ($request->filled('status')) {
            $manager->status = (int) $request->status;
        }

        $manager->save();

        logBusinessActivity('Managers', 'Update', $manager->id, "Updated bank manager: {$manager->name} ({$manager->email})", null, $businessId);

        Session::flash('message', __('messages.manager_updated_successfully') ?? 'Bank Manager updated successfully');
        Session::flash('icon', 'success');

        return redirect()->route('business.managers');
    }

    /**
     * Send a password setup/reset link to a bank manager
     */
    public function SendResetLink($id)
    {
        $businessId = $this->getBusinessId();
        $manager = BankManager::where('business_id', $businessId)->findOrFail($id);

        $token = $manager->generatePasswordSetupToken();
        $setupLink = route('business.manager.password.setup', ['token' => $token]);

        try {
            \Illuminate\Support\Facades\Mail::to($manager->email)->send(
                new \App\Mail\UserForgotPasswordMail($manager, $token, $setupLink)
            );
            logBusinessActivity('Managers', 'SendResetLink', $manager->id, "Sent password reset link to manager: {$manager->name} ({$manager->email})", null, $businessId);
            Session::flash('message', __('messages.password_reset_link_sent') ?? 'Password reset link sent to the manager.');
            Session::flash('icon', 'success');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send manager reset link: '.$e->getMessage());
            Session::flash('message', __('messages.something_went_wrong') ?? 'Failed to send password reset link.');
            Session::flash('icon', 'error');
        }

        return redirect()->route('business.managers');
    }

    /**
     * Toggle manager status (AJAX)
     */
    public function ChangeStatus(Request $request)
    {
        $businessId = $this->getBusinessId();

        $request->validate([
            'id' => 'required|exists:bank_managers,id',
            'status' => 'required|in:0,1',
        ]);

        $manager = BankManager::where('business_id', $businessId)->findOrFail($request->id);
        $manager->status = (int) $request->status;
        $manager->save();

        if ((int) $manager->status === 1) {
            \Illuminate\Support\Facades\Cache::forget("revoked_manager_{$manager->id}");
        } else {
            \Illuminate\Support\Facades\Cache::put("revoked_manager_{$manager->id}", true, now()->addDays(7));
        }

        logBusinessActivity('Managers', 'Status', $manager->id, 'Toggled bank manager status to '.($manager->status == 1 ? 'Active' : 'Inactive'), null, $businessId);

        return response()->json(['status' => 1]);
    }

    /**
     * Delete a bank manager
     */
    public function Delete($id)
    {
        $businessId = $this->getBusinessId();
        $manager = BankManager::where('business_id', $businessId)->findOrFail($id);
        $managerEmail = $manager->email;
        $managerFullName = $manager->name;

        $manager->delete();
        \Illuminate\Support\Facades\Cache::put("revoked_manager_{$id}", true, now()->addDays(7));

        $anonLabel = \App\Services\ActivityLogAnonymizer::anonymize($managerEmail, $managerFullName, (int) $id, (int) $id);
        logBusinessActivity('Managers', 'Delete', $id, "Deleted bank manager: {$anonLabel}", null, $businessId);

        Session::flash('message', __('messages.manager_deleted_successfully') ?? 'Bank Manager deleted successfully');
        Session::flash('icon', 'success');

        return redirect()->route('business.managers');
    }

    /**
     * Reset TOTP MFA for a bank manager so they can re-enroll on next login
     */
    public function ResetMfa($id)
    {
        $businessId = $this->getBusinessId();
        $manager = BankManager::where('business_id', $businessId)->findOrFail($id);

        $manager->mfa_secret = null;
        $manager->mfa_enabled_at = null;
        $manager->save();

        logBusinessActivity('Managers', 'ResetMFA', $manager->id, "Reset MFA for bank manager: {$manager->name} ({$manager->email})", null, $businessId);

        Session::flash('message', __('messages.mfa_reset_admin_success'));
        Session::flash('icon', 'success');

        return redirect()->route('business.managers');
    }

    /**
     * Get assignable users (employees and business-code users) for a bank manager
     */
    public function GetAssignments($id)
    {
        $businessId = $this->getBusinessId();
        $manager = BankManager::where('business_id', $businessId)->findOrFail($id);

        $employeeMap = Employee::where('business_id', $businessId)
            ->get(['email', 'department'])
            ->mapWithKeys(fn ($emp) => [strtolower($emp->email) => $emp->department]);

        $users = User::where('business_id', $businessId)
            ->orderBy('name')
            ->orderBy('surname')
            ->get(['id', 'name', 'surname', 'email', 'department', 'status'])
            ->map(function ($user) use ($employeeMap) {
                $emailKey = strtolower($user->email);
                $isEmployee = $employeeMap->has($emailKey);

                return [
                    'id' => $user->id,
                    'name' => trim($user->name.' '.($user->surname ?? '')),
                    'email' => $user->email,
                    'department' => $isEmployee ? ($employeeMap->get($emailKey) ?: $user->department) : $user->department,
                    'source' => $isEmployee ? 'employee' : 'business_code',
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'manager' => [
                'id' => $manager->id,
                'name' => $manager->name,
            ],
            'users' => $users,
            'assigned_ids' => $manager->assignedUserIds(),
        ]);
    }

    /**
     * Sync assigned users for a bank manager
     */
    public function SyncAssignments(Request $request, $id)
    {
        $businessId = $this->getBusinessId();
        $manager = BankManager::where('business_id', $businessId)->findOrFail($id);

        $request->validate([
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer',
        ]);

        $requestedIds = array_map('intval', $request->input('user_ids', []));

        // Enforce tenant isolation: only attach users belonging to this business
        $validUserIds = empty($requestedIds)
            ? []
            : User::where('business_id', $businessId)
                ->whereIn('id', $requestedIds)
                ->pluck('id')
                ->all();

        $manager->assignedUsers()->sync($validUserIds);

        logBusinessActivity(
            'Managers',
            'AssignUsers',
            $manager->id,
            "Updated assigned users for manager {$manager->name} ({$manager->email}): ".count($validUserIds).' user(s)',
            null,
            $businessId
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.manager_assignments_updated') ?? 'Assigned employees updated successfully.',
                'assigned_count' => count($validUserIds),
            ]);
        }

        Session::flash('message', __('messages.manager_assignments_updated') ?? 'Assigned employees updated successfully.');
        Session::flash('icon', 'success');

        return redirect()->route('business.managers');
    }
}
