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
        $hasBusinessGuard = auth()->guard('business')->check();
        $hasManagerGuard = auth()->guard('business_manager')->check();

        if (! $hasBusinessGuard && ! $hasManagerGuard) {
            return redirect()->route('business.login')->with('error', 'Please login to access business dashboard');
        }

        // Mixed guard state is invalid; fail closed.
        if ($hasBusinessGuard && $hasManagerGuard) {
            return $this->logoutAndRedirect($request, 'Please login to access business dashboard');
        }

        if ($hasManagerGuard) {
            $manager = auth()->guard('business_manager')->user();
            $business = $manager?->business;

            if (
                ! $manager
                || ! $manager->isActive()
                || \Illuminate\Support\Facades\Cache::has("revoked_manager_{$manager->id}")
                || ! $business
                || (int) ($business->status ?? 0) !== 1
                || \Illuminate\Support\Facades\Cache::has("revoked_business_{$business->id}")
            ) {
                return $this->logoutAndRedirect($request, 'Your manager account is inactive.');
            }

            // Safely restore manager role metadata when returning via a valid business_manager remember cookie.
            syncRememberedBusinessSession();

            if (session('business_role') !== 'manager') {
                return $this->logoutAndRedirect($request, 'Please login to access business dashboard');
            }

            $actor = $manager;
            $role = 'manager';
        } else {
            $business = auth()->guard('business')->user();
            if (! $business || (int) ($business->status ?? 0) !== 1 || \Illuminate\Support\Facades\Cache::has("revoked_business_{$business->id}")) {
                return $this->logoutAndRedirect($request, 'Your bank account is inactive.');
            }

            $role = session('business_role');
            if ($role === 'manager') {
                $managerId = (int) session('manager_id');
                $manager = $managerId > 0
                    ? \App\Models\BankManager::where('id', $managerId)->where('business_id', $business->id)->first()
                    : null;

                if (! $manager || ! $manager->isActive() || \Illuminate\Support\Facades\Cache::has("revoked_manager_{$managerId}")) {
                    return $this->logoutAndRedirect($request, 'Your manager account is inactive.');
                }

                $actor = $manager;
            } elseif ($role === 'admin') {
                $actor = $business;
            } else {
                // Reject un-roled business guard sessions (fail closed).
                return $this->logoutAndRedirect($request, 'Please login to access business dashboard');
            }
        }

        // Enforce mandatory TOTP MFA for Bank Admins and Bank Managers (skip only when Super Admin impersonates a Bank Admin)
        if (! (session()->has('admin_impersonate_id') && $role === 'admin') && ! $request->routeIs('business.mfa.*') && ! $request->routeIs('business.logout')) {
            if (! session('mfa_verified_business')) {
                if (! $actor || ! $actor->mfa_secret || ! $actor->mfa_enabled_at) {
                    return redirect()->route('business.mfa.setup');
                }

                return redirect()->route('business.mfa.verify');
            }
        }

        return $next($request);
    }

    private function logoutAndRedirect(Request $request, string $message): Response
    {
        session()->forget(['business_role', 'manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business', 'admin_impersonate_id']);
        auth()->guard('business')->logout();
        auth()->guard('business_manager')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('business.login')->with('error', $message);
    }
}
