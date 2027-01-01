<?php

namespace App\Http\Controllers;

use App\Models\BankManager;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MfaController extends Controller
{
    public function __construct(private TotpService $totp) {}

    public function showSetup(Request $request)
    {
        [$context, $actor, $label] = $this->resolveContext($request);
        if (! $actor) {
            return redirect()->route($context === 'admin' ? 'login' : 'business.login');
        }

        if ($actor->mfa_secret && $actor->mfa_enabled_at) {
            return redirect()->route($context === 'admin' ? 'admin.mfa.verify' : 'business.mfa.verify');
        }

        $pendingKey = "mfa_pending_secret_{$context}";
        $secret = session($pendingKey);
        if (! $secret) {
            $secret = $this->totp->generateSecret();
            session([$pendingKey => $secret]);
        }

        $otpAuthUri = $this->totp->getOtpAuthUri(config('app.name', 'NegoMaster'), $label, $secret);

        return view('auth.mfa-setup', [
            'context' => $context,
            'secret' => $secret,
            'otpAuthUri' => $otpAuthUri,
            'accountLabel' => $label,
            'submitRoute' => route($context === 'admin' ? 'admin.mfa.setup.confirm' : 'business.mfa.setup.confirm'),
            'skipRoute' => route($context === 'admin' ? 'admin.mfa.setup.skip' : 'business.mfa.setup.skip'),
            'logoutRoute' => route($context === 'admin' ? 'logout' : 'business.logout'),
        ]);
    }

    public function confirmSetup(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        [$context, $actor] = $this->resolveContext($request);
        if (! $actor) {
            return redirect()->route($context === 'admin' ? 'login' : 'business.login');
        }

        $pendingKey = "mfa_pending_secret_{$context}";
        $secret = session($pendingKey);

        if (! $secret || ! $this->totp->verifyCode($secret, $request->code)) {
            return back()->withErrors(['code' => __('messages.mfa_invalid_code') ?? 'Invalid verification code. Please try again.']);
        }

        $actor->mfa_secret = $secret;
        $actor->mfa_enabled_at = now();
        $actor->save();

        session()->forget($pendingKey);
        session(["mfa_verified_{$context}" => true]);
        $request->session()->regenerate();

        return redirect()->intended($this->defaultDashboardRoute($context));
    }

    /**
     * Allow users without MFA enrolled to skip MFA setup for the current session.
     */
    public function skipSetup(Request $request)
    {
        [$context, $actor] = $this->resolveContext($request);
        if (! $actor) {
            return redirect()->route($context === 'admin' ? 'login' : 'business.login');
        }

        if ($actor->mfa_secret && $actor->mfa_enabled_at) {
            return redirect()->route($context === 'admin' ? 'admin.mfa.verify' : 'business.mfa.verify');
        }

        session()->forget("mfa_pending_secret_{$context}");
        session(["mfa_verified_{$context}" => true]);

        return redirect()->intended($this->defaultDashboardRoute($context));
    }

    public function showVerify(Request $request)
    {
        [$context, $actor, $label] = $this->resolveContext($request);
        if (! $actor) {
            return redirect()->route($context === 'admin' ? 'login' : 'business.login');
        }

        if (! $actor->mfa_secret || ! $actor->mfa_enabled_at) {
            return redirect()->route($context === 'admin' ? 'admin.mfa.setup' : 'business.mfa.setup');
        }

        if (session("mfa_verified_{$context}")) {
            return redirect()->to($this->defaultDashboardRoute($context));
        }

        return view('auth.mfa-verify', [
            'context' => $context,
            'accountLabel' => $label,
            'submitRoute' => route($context === 'admin' ? 'admin.mfa.verify.submit' : 'business.mfa.verify.submit'),
            'emailOtpRoute' => route($context === 'admin' ? 'admin.mfa.email_otp' : 'business.mfa.email_otp'),
            'logoutRoute' => route($context === 'admin' ? 'logout' : 'business.logout'),
        ]);
    }

    public function sendEmailOtp(Request $request)
    {
        [$context, $actor, $label] = $this->resolveContext($request);
        if (! $actor || ! $actor->mfa_secret) {
            return redirect()->route($context === 'admin' ? 'login' : 'business.login');
        }

        $otpKey = "mfa_email_otp_{$context}";
        $existing = session($otpKey);
        if ($existing && isset($existing['sent_at']) && (time() - $existing['sent_at']) < 60) {
            return back()->withErrors(['code' => __('messages.mfa_email_otp_cooldown')]);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        session([
            $otpKey => [
                'hash' => Hash::make($otp),
                'expires_at' => now()->addMinutes(10)->timestamp,
                'sent_at' => time(),
                'attempts' => 0,
            ],
        ]);

        try {
            Mail::to($label)->send(new \App\Mail\DailyMail(
                __('messages.mfa_email_otp_subject').' - '.config('app.name'),
                'emails.mfa-otp',
                ['name' => $actor->name ?? $label, 'otp' => $otp]
            ));
        } catch (\Exception $e) {
            Log::error('Failed to send MFA backup email OTP: '.$e->getMessage());

            return back()->withErrors(['code' => __('messages.mfa_email_otp_send_failed')]);
        }

        return back()->with('mfa_status', __('messages.mfa_email_otp_sent'));
    }

    public function verify(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        [$context, $actor] = $this->resolveContext($request);
        if (! $actor || ! $actor->mfa_secret) {
            return redirect()->route($context === 'admin' ? 'login' : 'business.login');
        }

        $normalizedCode = preg_replace('/\s+/', '', $request->code);
        $totpValid = $this->totp->verifyCode($actor->mfa_secret, $normalizedCode);
        $emailOtpValid = false;

        if (! $totpValid) {
            $otpKey = "mfa_email_otp_{$context}";
            $emailOtp = session($otpKey);
            if ($emailOtp && ($emailOtp['expires_at'] ?? 0) >= time()) {
                if (Hash::check($normalizedCode, $emailOtp['hash'] ?? '')) {
                    $emailOtpValid = true;
                    session()->forget($otpKey);
                } else {
                    $attempts = (int) ($emailOtp['attempts'] ?? 0) + 1;
                    if ($attempts >= 5) {
                        session()->forget($otpKey);
                    } else {
                        $emailOtp['attempts'] = $attempts;
                        session([$otpKey => $emailOtp]);
                    }
                }
            }
        }

        if (! $totpValid && ! $emailOtpValid) {
            return back()->withErrors(['code' => __('messages.mfa_invalid_code') ?? 'Invalid authentication code. Please try again.']);
        }

        if ($request->boolean('reset_mfa')) {
            $actor->mfa_secret = null;
            $actor->mfa_enabled_at = null;
            $actor->save();

            session()->forget(["mfa_verified_{$context}", "mfa_pending_secret_{$context}"]);

            return redirect()
                ->route($context === 'admin' ? 'admin.mfa.setup' : 'business.mfa.setup')
                ->with('mfa_status', __('messages.mfa_reset_success_setup'));
        }

        session(["mfa_verified_{$context}" => true]);
        $request->session()->regenerate();

        return redirect()->intended($this->defaultDashboardRoute($context));
    }

    /**
     * Resolve guard context ('admin' or 'business'), the active actor model, and account label.
     */
    private function resolveContext(Request $request): array
    {
        if ($request->routeIs('admin.*')) {
            $user = Auth::user();

            return ['admin', $user, $user?->email ?? 'admin'];
        }

        if (Auth::guard('business_manager')->check()) {
            $manager = Auth::guard('business_manager')->user();

            return ['business', $manager, $manager?->email ?? 'manager'];
        }

        if (Auth::guard('business')->check()) {
            $business = Auth::guard('business')->user();

            if (session('business_role') === 'manager' && session('manager_id')) {
                $manager = BankManager::where('business_id', $business->id)->find((int) session('manager_id'));

                return ['business', $manager, $manager?->email ?? 'manager'];
            }

            if (session('business_role') === 'admin') {
                return ['business', $business, $business?->email ?? 'business'];
            }
        }

        return ['business', null, 'business'];
    }

    private function defaultDashboardRoute(string $context): string
    {
        if ($context === 'admin') {
            return route('dashboard');
        }

        if (isBusinessManagerSession()) {
            return route('business.skill-assessment.exam-results');
        }

        return route('business.dashboard');
    }
}
