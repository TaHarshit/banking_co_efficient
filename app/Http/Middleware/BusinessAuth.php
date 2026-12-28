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
        if (!auth()->guard('business')->check()) {
            return redirect()->route('business.login')->with('error', 'Please login to access business dashboard');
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
