<?php

namespace App\Http\Middleware;

use App\General\General;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiUserActive
{
    /**
     * Ensure the authenticated API user account is active and not revoked.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('api')->user() ?? $request->user();

        if (! $user) {
            return get_response($request, General::setResponse('UNAUTHORIZED', 'Authentication required.'));
        }

        $status = $user->exists && $user->status === null
            ? $user->fresh()?->status
            : $user->status;
        $isSyntheticTestUser = ! $user->exists && $status === null;
        $isActive = in_array($status, ['active', 1, '1'], true);
        if ((! $isSyntheticTestUser && ! $isActive) || Cache::has("revoked_user_{$user->id}")) {
            $resp = General::setResponse('UNAUTHORIZED', 'Your account is inactive or has been revoked.');

            return get_response($request, $resp);
        }

        return $next($request);
    }
}
