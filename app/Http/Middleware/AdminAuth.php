<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Check if user is authenticated with the default guard (admin)
        if (! auth()->check()) {
            return redirect()->route('login')->with('error', 'Please login to access admin panel');
        }

        // Only admins (user_type 1) can access admin panel
        $user = auth()->user();
        if (! $user || ($user->user_type != 1 && strtolower((string) $user->user_type) !== 'admin')) {
            auth()->guard('web')->logout();

            return redirect()->route('login')->with('error', 'Access denied. Administrator privileges required.');
        }

        // Enforce active admin account status on every request
        if (! in_array($user->status, [1, '1', 'active'], true) || \Illuminate\Support\Facades\Cache::has("revoked_user_{$user->id}")) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Your administrator account is inactive.');
        }

        // Prevent business users or bank managers from accessing admin panel
        if (auth()->guard('business')->check() || auth()->guard('business_manager')->check()) {
            if (session()->has('admin_impersonate_id') && auth()->guard('business')->check() && ! auth()->guard('business_manager')->check()) {
                session()->forget(['admin_impersonate_id', 'business_role']);
                auth()->guard('business')->logout();
            } else {
                session()->forget(['business_role', 'manager_id', 'manager_name', 'manager_email', 'manager_department', 'mfa_verified_business', 'mfa_pending_secret_business']);
                auth()->guard('business')->logout();
                auth()->guard('business_manager')->logout();

                return redirect()->route('business.login')->with('error', 'Please use business login');
            }
        }

        // Enforce mandatory TOTP MFA for Super Admin accounts
        if (! $request->routeIs('admin.mfa.*') && ! $request->routeIs('logout')) {
            $user = auth()->user();
            if (! session('mfa_verified_admin')) {
                if (! $user->mfa_secret || ! $user->mfa_enabled_at) {
                    return redirect()->route('admin.mfa.setup');
                }

                return redirect()->route('admin.mfa.verify');
            }
        }

        return $next($request);
    }
}
