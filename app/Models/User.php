<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Mail\UserForgotPasswordMail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_type',
        'name',
        'surname',
        'username',
        'email',
        'phone_no',
        'profile_image',
        'password',
        'business_id',
        'status',
        'ai_profile_consent',
        'ai_profile_consented_at',
        'ai_profile_consent_withdrawn_at',
        'ai_profile_consent_version',
        'privacy_policy_accepted_at',
        'privacy_policy_version',
        'job_title',
        'institution',
        'department',
        'year_of_experience',
        'subscribe_newsletter',
        'free_analyses_used',
        'paid_analyses_credits',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'api_token',
        'device_token',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'free_analyses_used' => 'integer',
            'paid_analyses_credits' => 'integer',
            'mfa_secret' => 'encrypted',
            'mfa_enabled_at' => 'datetime',
            'ai_profile_consent' => 'boolean',
            'ai_profile_consented_at' => 'datetime',
            'ai_profile_consent_withdrawn_at' => 'datetime',
            'privacy_policy_accepted_at' => 'datetime',
            // 'password' => 'hashed',
        ];
    }

    /**
     * Get the business that the user belongs to.
     */
    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the bank managers this user is assigned to.
     */
    public function assignedManagers()
    {
        return $this->belongsToMany(BankManager::class, 'bank_manager_user', 'user_id', 'bank_manager_id')
            ->withTimestamps();
    }

    /**
     * Get the user's responses from the onboarding/signup questionnaire.
     */
    public function responses()
    {
        return $this->hasMany(UserResponse::class);
    }

    /**
     * Get the chat sessions for the user.
     */
    public function chatSessions()
    {
        return $this->hasMany(ChatSession::class);
    }

    /**
     * Get the coaching requests submitted by the user.
     */
    public function coachingRequests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CoachingRequest::class);
    }

    /**
     * Get the coaching bookings for the user.
     */
    public function coachingBookings(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CoachingBooking::class);
    }

    /**
     * Generates a text summary of the user's behavioral profile based on their signup responses.
     * Excludes consent-gated ("Your negotiation style") responses unless the user has explicitly consented.
     */
    public function getAiBehaviorProfile()
    {
        $hasConsent = $this->ai_profile_consent === true;

        $responses = $this->responses()
            ->with('question.section', 'option')
            ->get()
            ->filter(function ($response) use ($hasConsent) {
                $requiresConsent = (bool) ($response->question?->section?->requires_consent ?? false);

                return ! $requiresConsent || $hasConsent;
            });

        if ($responses->isEmpty()) {
            return 'No behavioral profile data available for this user.';
        }

        $profile = "USER BEHAVIORAL PROFILE:\n";
        foreach ($responses as $response) {
            if (! $response->question) {
                continue;
            }
            $questionText = $response->question->question_text_en;
            $value = $response->getValue();
            if ($value) {
                $profile .= "- {$questionText}: {$value}\n";
            }
        }

        return $profile;
    }

    /**
     * Check whether the user has stored responses in any consent-gated section.
     */
    public function hasNegotiationStyleResponses(): bool
    {
        return $this->responses()
            ->whereHas('question.section', fn ($q) => $q->where('requires_consent', true))
            ->exists();
    }

    /**
     * True when a legacy user already answered the Negotiation Style section
     * before consent tracking existed and must be prompted on next login.
     */
    public function mustPromptAiProfileConsent(): bool
    {
        return $this->ai_profile_consent === null && $this->hasNegotiationStyleResponses();
    }

    /**
     * Get subscriptions for this user
     */
    public function subscriptions()
    {
        return $this->hasMany(UserSubscriptions::class, 'user_id')->orderBy('id', 'desc');
    }

    /**
     * Check if user is associated with a business
     */
    public function isUnderBusiness(): bool
    {
        return ! empty($this->business_id) || $this->isBankAdmin();
    }

    /**
     * Check if user's email is registered as a bank admin in businesses table.
     */
    public function isBankAdmin(): bool
    {
        if (empty($this->email)) {
            return false;
        }

        if ($this->relationLoaded('business') && $this->business && strtolower(trim($this->business->email)) === strtolower(trim($this->email))) {
            return true;
        }

        return Business::where('email', strtolower(trim($this->email)))->exists();
    }

    /**
     * Get the business that this user administers (matching their email in businesses table).
     */
    public function getAdministeredBusinessAttribute(): ?Business
    {
        if (empty($this->email)) {
            return null;
        }

        if ($this->relationLoaded('business') && $this->business && strtolower(trim($this->business->email)) === strtolower(trim($this->email))) {
            return $this->business;
        }

        return Business::where('email', strtolower(trim($this->email)))->first();
    }

    /**
     * Check if user has an active subscription (either directly or through their business)
     */
    public function isSubscriptionActive(): bool
    {
        // Admins have an active subscription tier for system testing
        if ((int) $this->user_type === 1) {
            return true;
        }

        if ($this->isUnderBusiness()) {
            return $this->business ? $this->business->isSubscriptionActive() : false;
        }

        return $this->getActiveIndividualSubscription() !== null;
    }

    /**
     * Get client cases for this user
     */
    public function cases()
    {
        return $this->hasMany(ClientCase::class, 'user_id');
    }

    /**
     * Get the active individual subscription period (excludes one-time recharge audit rows)
     */
    public function getActiveIndividualSubscription(): ?UserSubscriptions
    {
        if (! $this->exists) {
            return null;
        }

        return app(\App\Services\QuotaService::class)->getActiveSubscription($this);
    }

    /**
     * Get the active plan model for this user
     */
    public function getActivePlan(): ?Plans
    {
        // 0. Admin testing tier
        if ((int) $this->user_type === 1) {
            return Plans::where('status', 1)->orderBy('price', 'desc')->first()
                ?? Plans::first();
        }

        // 1. Business plan inheritance
        if ($this->isUnderBusiness() && $this->business && $this->business->isSubscriptionActive()) {
            return $this->business->plan;
        }

        // 2. Active individual subscription period (Launch / Trial / Monthly / 12 Months)
        $activeSub = $this->getActiveIndividualSubscription();
        if ($activeSub && $activeSub->plan) {
            return $activeSub->plan;
        }

        return null;
    }

    /**
     * Number of remaining free analyses (legacy accessor retained for backward compatibility)
     */
    public function getRemainingFreeAnalyses(): int
    {
        $summary = app(\App\Services\QuotaService::class)->getSummary($this);

        return (int) ($summary['analyses_remaining'] ?? 0);
    }

    /**
     * Number of remaining recharge/paid consumable analysis credits
     */
    public function getPaidCredits(): int
    {
        $summary = app(\App\Services\QuotaService::class)->getSummary($this);

        return (int) ($summary['recharge_analyses_remaining'] ?? 0);
    }

    /**
     * Under Pricing v2, individual plans are capped per period (unlimited only for admin or during launch phase).
     */
    public function isUnlimited(): bool
    {
        return (int) $this->user_type === 1 || config('pricing.phase') === 'launch';
    }

    /**
     * Total available analyses (null only for admin)
     */
    public function getTotalAvailableAnalyses(): ?int
    {
        $summary = app(\App\Services\QuotaService::class)->getSummary($this);

        return $summary['analyses_remaining'];
    }

    /**
     * Check if user is entitled to run a new analysis
     */
    public function canRunAnalysis(): bool
    {
        if ($this->isUnlimited()) {
            return true;
        }

        $summary = app(\App\Services\QuotaService::class)->getSummary($this);
        if (! $summary['is_active']) {
            return false;
        }

        return $summary['analyses_remaining'] === null || $summary['analyses_remaining'] > 0;
    }

    /**
     * Check if user is entitled to ask an AI Assistant question
     */
    public function canAskQuestion(): bool
    {
        if ($this->isUnlimited()) {
            return true;
        }

        $summary = app(\App\Services\QuotaService::class)->getSummary($this);
        if (! $summary['is_active']) {
            return false;
        }

        return $summary['questions_remaining'] === null || $summary['questions_remaining'] > 0;
    }

    /**
     * Check if user is eligible to purchase a Recharge pack (12-month subscribers only)
     */
    public function canBuyRecharge(): bool
    {
        $summary = app(\App\Services\QuotaService::class)->getSummary($this);

        return (bool) ($summary['can_buy_recharge'] ?? false);
    }

    /**
     * Check if user can export PDF for a specific case
     */
    public function canExportCasePdf(?ClientCase $case = null): bool
    {
        if (config('pricing.phase') === 'launch' || (int) $this->user_type === 1) {
            return true;
        }

        if ($this->isUnderBusiness() && $this->business && $this->business->isSubscriptionActive()) {
            return true;
        }

        $activePlan = $this->getActivePlan();
        if ($activePlan && $activePlan->canExportPdf()) {
            return true;
        }

        return (bool) ($case && $case->can_export_pdf);
    }

    /**
     * Check if user can export multi-case summary PDF
     */
    public function canExportSummaryPdf(): bool
    {
        if (config('pricing.phase') === 'launch' || (int) $this->user_type === 1) {
            return true;
        }

        if ($this->isUnderBusiness() && $this->business && $this->business->isSubscriptionActive()) {
            return true;
        }

        $activePlan = $this->getActivePlan();

        return (bool) ($activePlan && $activePlan->canExportPdf());
    }

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        Mail::to($this->email)->send(new UserForgotPasswordMail($this, $token));
    }
}
