<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BusinessAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->guard('business')->check()) {
            return redirect()->route('business.login')->with('error', 'Please login to access business dashboard');
        }

        $business = auth()->guard('business')->user();
        if (! $business || (int) ($business->status ?? 0) !== 1 || \Illuminate\Support\Facades\Cache::has("revoked_business_{$business->id}")) {
            auth()->guard('business')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('business.login')->with('error', 'Your bank account is inactive.');
        }

        if (session('business_role') === 'manager' && session('manager_id')) {
            $managerId = (int) session('manager_id');
            $manager = \App\Models\BankManager::where('id', $managerId)
                ->where('business_id', $business->id)
                ->first();

            if (($manager && ! $manager->isActive()) || \Illuminate\Support\Facades\Cache::has("revoked_manager_{$managerId}")) {
                session()->forget(['business_role', 'manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);
                auth()->guard('business')->logout();

                return redirect()->route('business.login')->with('error', 'Your manager account is inactive.');
            }
        }

        // Enforce mandatory TOTP MFA for Bank Admins and Bank Managers (skip when Super Admin impersonates)
        if (! session()->has('admin_impersonate_id') && ! $request->routeIs('business.mfa.*') && ! $request->routeIs('business.logout')) {
            if (! session('mfa_verified_business')) {
                $actor = (session('business_role') === 'manager' && session('manager_id'))
                    ? \App\Models\BankManager::find(session('manager_id'))
                    : auth()->guard('business')->user();

                if (! $actor || ! $actor->mfa_secret || ! $actor->mfa_enabled_at) {
                    return redirect()->route('business.mfa.setup');
                }

                return redirect()->route('business.mfa.verify');
            }
        }

        return $next($request);
    }
}
