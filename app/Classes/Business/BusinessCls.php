<?php

namespace App\Classes\Business;

use App\Repositories\Admin\BusinessRepository;
use Exception;
use Illuminate\Support\Facades\Auth;

class BusinessCls
{
    protected $BusinessRep;

    public function __construct(BusinessRepository $BusinessRep)
    {
        $this->BusinessRep = $BusinessRep;
    }

    public function SetupPassword($token, $password)
    {
        try {
            $business = $this->BusinessRep->SetupPassword($token, $password);

            if (! $business) {
                return [
                    'success' => false,
                    'message' => 'Invalid or expired token',
                ];
            }

            return [
                'success' => true,
                'message' => 'Password set up successfully',
                'business' => $business,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function Login($email, $password, $remember = false)
    {
        try {
            $email = strtolower(trim((string) $email));
            $remember = (bool) $remember;

            // 1. First attempt: Bank Admin (Business account)
            // Note: businesses table has no remember_token column, so pass false to avoid SQL errors.
            if (Auth::guard('business')->attempt(['email' => $email, 'password' => $password], false)) {
                $business = Auth::guard('business')->user();

                if ($business->status != 1) {
                    Auth::guard('business')->logout();
                    session()->forget(['business_role', 'manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);

                    return [
                        'success' => false,
                        'message' => 'Your account is inactive. Please contact administrator.',
                    ];
                }

                Auth::guard('business_manager')->logout();
                session()->forget(['manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);
                session(['business_role' => 'admin']);

                return [
                    'success' => true,
                    'message' => 'Login successful',
                    'business' => $business,
                ];
            }

            // 2. Second attempt: Bank Manager (uses its own dedicated guard, never the Business admin guard)
            $manager = \App\Models\BankManager::with('business')->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($manager && \Illuminate\Support\Facades\Hash::check($password, $manager->password)) {
                if ($manager->status != 1) {
                    return [
                        'success' => false,
                        'message' => 'Your manager account is inactive. Please contact your bank administrator.',
                    ];
                }

                if (! $manager->business || $manager->business->status != 1) {
                    return [
                        'success' => false,
                        'message' => 'Your bank account is inactive. Please contact administrator.',
                    ];
                }

                Auth::guard('business')->logout();
                session()->forget(['mfa_verified_business', 'mfa_pending_secret_business', 'admin_impersonate_id']);
                session([
                    'business_role' => 'manager',
                    'manager_id' => $manager->id,
                    'manager_name' => $manager->name,
                    'manager_email' => $manager->email,
                    'manager_department' => $manager->department,
                ]);

                Auth::guard('business_manager')->login($manager, $remember);

                return [
                    'success' => true,
                    'message' => 'Login successful',
                    'business' => $manager->business,
                    'is_manager' => true,
                ];
            }

            return [
                'success' => false,
                'message' => 'Invalid email or password',
            ];
        } catch (Exception $e) {
            Auth::guard('business')->logout();
            Auth::guard('business_manager')->logout();
            session()->forget(['business_role', 'manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function GetProfile($businessId)
    {
        try {
            return $this->BusinessRep->GetBusiness($businessId);
        } catch (Exception $e) {
            return null;
        }
    }

    public function UpdateProfile($id, $name, $logo, $address, $contactEmail = null)
    {
        try {
            $business = $this->BusinessRep->GetBusiness($id);

            if (! $business) {
                return [
                    'success' => false,
                    'message' => 'Business not found',
                ];
            }

            $this->BusinessRep->StoreBusiness($name, $business->email, $logo, $address, $business->status, $id, [], $contactEmail);

            return [
                'success' => true,
                'message' => 'Profile updated successfully',
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
