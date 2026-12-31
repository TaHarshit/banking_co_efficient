<?php

namespace App\Services;

use App\Models\AiJob;
use App\Models\ChatHistory;
use App\Models\ChatSession;
use App\Models\Client;
use App\Models\ClientCase;
use App\Models\CoachingBooking;
use App\Models\CoachingPayment;
use App\Models\CoachingRequest;
use App\Models\ContactUs;
use App\Models\EmailSubscribe;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\SkillAssessmentExam;
use App\Models\SkillAssessmentExamAnswer;
use App\Models\User;
use App\Models\UserResponse;
use App\Models\UserSubscriptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GdprErasureService
{
    /**
     * Erase or anonymize all personal data owned by a user while preserving statutory accounting rows (GDPR Art. 17(3)(b)).
     */
    public function eraseUserData(User $user, ?int $actorIdForLogs = null, bool $hardDeleteUserRow = false): string
    {
        $userId = (int) $user->id;
        $rawEmail = (string) ($user->email ?? '');
        $normalizedEmail = strtolower(trim($rawEmail));
        $fullName = trim(($user->name ?? '').' '.($user->surname ?? ''));

        return DB::transaction(function () use (
            $user,
            $userId,
            $rawEmail,
            $normalizedEmail,
            $fullName,
            $actorIdForLogs,
            $hardDeleteUserRow
        ): string {
            // 1. Revoke all active sessions and API tokens immediately
            Cache::put("revoked_user_{$userId}", true, now()->addDays(7));
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
            $user->tokens()->delete();

            // 2. Delete uploaded profile image if present
            if (! empty($user->profile_image) && Storage::exists('public/profile_image/'.$user->profile_image)) {
                Storage::delete('public/profile_image/'.$user->profile_image);
            }

            // 3. Free corporate seat / manager assignments
            if ($user->business_id && $normalizedEmail !== '') {
                Employee::where('business_id', $user->business_id)
                    ->whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])
                    ->delete();
            }

            if (Schema::hasTable('bank_manager_user')) {
                DB::table('bank_manager_user')->where('user_id', $userId)->delete();
            }

            // 4. Anonymize activity logs referencing the user before scrubbing user PII
            $anonLabel = ActivityLogAnonymizer::anonymize(
                $rawEmail,
                $fullName,
                $userId,
                $actorIdForLogs,
                $user->phone_no
            );

            // 5. Purge situation, AI chat, questionnaire, exam, and notification data
            if (Schema::hasTable('chat_histories')) {
                ChatHistory::where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('chat_sessions')) {
                ChatSession::where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('client_cases')) {
                $caseIds = ClientCase::where('user_id', $userId)->pluck('id');
                if ($caseIds->isNotEmpty() && Schema::hasTable('ai_jobs')) {
                    AiJob::whereIn('case_id', $caseIds)->delete();
                }
            }
            if (Schema::hasTable('ai_jobs')) {
                AiJob::where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('client_cases')) {
                ClientCase::where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('clients')) {
                Client::where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('user_responses')) {
                UserResponse::where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('skill_assessment_exams')) {
                $examIds = SkillAssessmentExam::where('user_id', $userId)->pluck('id');
                if ($examIds->isNotEmpty() && Schema::hasTable('skill_assessment_exam_answers')) {
                    SkillAssessmentExamAnswer::whereIn('skill_assessment_exam_id', $examIds)->delete();
                }
                SkillAssessmentExam::where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('notifications')) {
                Notification::where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('book_access_logs')) {
                DB::table('book_access_logs')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('launch_usage_counters')) {
                DB::table('launch_usage_counters')->where('user_id', $userId)->delete();
            }

            // 6. Erase newsletter and support correspondence matching this user
            if ($normalizedEmail !== '') {
                if (Schema::hasTable('email_subscribes')) {
                    EmailSubscribe::whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])->delete();
                }
                if (Schema::hasTable('contact_us')) {
                    ContactUs::whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])->delete();
                }
            }
            if (Schema::hasTable('contact_us')) {
                ContactUs::where('replied_by', $userId)->update(['replied_by' => null]);
            }

            // 7. Coaching erasure + Art. 17(3)(b) accounting retention for paid/refunded transactions
            $this->eraseOrAnonymizeCoachingRecords($userId);

            // 8. Detach and scrub PII from subscription accounting ledger
            if (Schema::hasTable('user_subscriptions')) {
                UserSubscriptions::where('user_id', $userId)->update([
                    'user_id' => null,
                    'user_name' => null,
                    'user_email' => null,
                    'receipt_id' => null,
                    'purchase_token' => null,
                    'transaction_id' => null,
                    'original_transaction_id' => null,
                    'raw_response' => null,
                    'notes' => null,
                ]);
            }

            // 9. Hard-delete (Admin) or anonymize user record (Self-service GDPR deletion)
            if ($hardDeleteUserRow) {
                User::where('id', $userId)->delete();
            } else {
                $deletedEmail = 'deleted_'.time().'_'.Str::random(10).'@deleted.local';
                $scrubFields = [
                    'name' => 'deleted_user',
                    'surname' => null,
                    'email' => $deletedEmail,
                    'username' => null,
                    'phone_no' => null,
                    'dob' => null,
                    'country_code' => null,
                    'apple_id' => null,
                    'google_id' => null,
                    'job_title' => null,
                    'institution' => null,
                    'department' => null,
                    'year_of_experience' => null,
                    'password' => Hash::make(Str::random(32)),
                    'remember_token' => null,
                    'profile_image' => null,
                    'device_token' => null,
                    'api_token' => null,
                    'business_id' => null,
                    'status' => 'deleted',
                ];

                $optionalNullables = [
                    'platform' => null,
                    'mfa_secret' => null,
                    'mfa_enabled_at' => null,
                    'ai_profile_consent' => null,
                    'ai_profile_consented_at' => null,
                    'ai_profile_consent_withdrawn_at' => null,
                    'ai_profile_consent_version' => null,
                    'privacy_policy_accepted_at' => null,
                    'privacy_policy_version' => null,
                    'subscribe_newsletter' => false,
                ];

                foreach ($optionalNullables as $col => $val) {
                    if (Schema::hasColumn('users', $col)) {
                        $scrubFields[$col] = $val;
                    }
                }

                User::where('id', $userId)->update($scrubFields);
            }

            return $anonLabel;
        });
    }

    /**
     * Anonymize business-linked logs and subscription PII when an enterprise account is deleted.
     */
    public function anonymizeBusinessRecords(int $businessId, ?string $name = null, ?string $email = null, ?string $contactEmail = null): void
    {
        if (Schema::hasTable('user_subscriptions')) {
            UserSubscriptions::where('business_id', $businessId)->update([
                'user_name' => null,
                'user_email' => null,
                'notes' => null,
                'raw_response' => null,
            ]);
        }

        ActivityLogAnonymizer::anonymize($email, $name, $businessId);
        if (! empty($contactEmail) && strtolower(trim($contactEmail)) !== strtolower(trim((string) $email))) {
            ActivityLogAnonymizer::anonymize($contactEmail, $name, $businessId);
        }
    }

    /**
     * Build a structured GDPR Art. 15/20 data portability export for the authenticated user.
     */
    public function exportUserData(User $user): array
    {
        $userId = (int) $user->id;
        $user->load('business:id,name,business_code,status');

        $clients = Client::where('user_id', $userId)
            ->orderBy('id')
            ->get(['id', 'client_id', 'client_alias', 'notes', 'ai_summary', 'summary_updated_at', 'created_at', 'updated_at']);

        $clientCases = ClientCase::where('user_id', $userId)
            ->orderBy('id')
            ->get([
                'id',
                'client_id',
                'case_reference',
                'client_alias',
                'context_overview',
                'case_details',
                'ai_analysis',
                'action_plan',
                'client_summary',
                'user_question',
                'plan_rating',
                'created_at',
                'updated_at',
            ]);

        $chatSessions = ChatSession::where('user_id', $userId)
            ->with(['messages' => function ($query): void {
                $query->select(['id', 'chat_session_id', 'user_id', 'question', 'answer', 'suggestions', 'reference_pages', 'created_at']);
            }])
            ->orderBy('id')
            ->get(['id', 'title', 'created_at', 'updated_at']);

        $standaloneChats = Schema::hasTable('chat_histories')
            ? ChatHistory::where('user_id', $userId)
                ->whereNull('chat_session_id')
                ->orderBy('id')
                ->get(['id', 'question', 'answer', 'suggestions', 'reference_pages', 'created_at'])
            : collect();

        $questionnaireResponses = UserResponse::where('user_id', $userId)
            ->orderBy('id')
            ->get(['id', 'question_id', 'response_type', 'option_id', 'response_value', 'rating_value', 'created_at', 'updated_at']);

        $skillExams = SkillAssessmentExam::where('user_id', $userId)
            ->with(['answers' => function ($query): void {
                $query->select([
                    'id',
                    'skill_assessment_exam_id',
                    'skill_assessment_question_id',
                    'text_answer',
                    'selected_option_ids',
                    'score',
                    'created_at',
                ]);
            }])
            ->orderBy('id')
            ->get([
                'id',
                'skill_assessment_exam_template_id',
                'skill_assessment_section_id',
                'total_score',
                'max_score',
                'percentage',
                'status',
                'started_at',
                'completed_at',
                'created_at',
            ]);

        $coachingRequests = Schema::hasTable('coaching_requests')
            ? CoachingRequest::where('user_id', $userId)
                ->orderBy('id')
                ->get([
                    'id',
                    'topic_id',
                    'topic_title',
                    'format',
                    'preferred_slots',
                    'notes',
                    'proposed_starts_at',
                    'duration_minutes',
                    'is_paid',
                    'price_chf',
                    'status',
                    'responded_at',
                    'created_at',
                ])
            : collect();

        $coachingBookings = Schema::hasTable('coaching_bookings')
            ? CoachingBooking::where('user_id', $userId)
                ->with(['payments' => function ($query): void {
                    $query->select(['id', 'coaching_booking_id', 'amount_chf', 'currency', 'status', 'paid_at', 'created_at']);
                }])
                ->orderBy('id')
                ->get([
                    'id',
                    'coaching_session_id',
                    'coaching_request_id',
                    'coach_id',
                    'starts_at',
                    'ends_at',
                    'seat_count',
                    'amount_chf',
                    'payment_status',
                    'booking_status',
                    'created_at',
                ])
            : collect();

        $subscriptions = UserSubscriptions::where('user_id', $userId)
            ->orderBy('id')
            ->get([
                'id',
                'plan_id',
                'purchase_from',
                'environment',
                'subscription_start_date',
                'subscription_end_date',
                'amount',
                'payment_status',
                'status',
                'created_at',
            ]);

        $bookAccessLogs = Schema::hasTable('book_access_logs')
            ? DB::table('book_access_logs')
                ->where('user_id', $userId)
                ->orderBy('id')
                ->get(['id', 'book_id', 'document_id', 'platform', 'app_version', 'expires_at', 'created_at'])
            : collect();

        return [
            'exported_at' => now()->toIso8601String(),
            'profile' => [
                'id' => $user->id,
                'name' => $user->name,
                'surname' => $user->surname,
                'username' => $user->username,
                'email' => $user->email,
                'phone_no' => $user->phone_no,
                'country_code' => $user->country_code,
                'dob' => $user->dob,
                'job_title' => $user->job_title,
                'institution' => $user->institution,
                'department' => $user->department,
                'year_of_experience' => $user->year_of_experience,
                'status' => $user->status,
                'subscribe_newsletter' => (bool) $user->subscribe_newsletter,
                'business' => $user->business ? [
                    'id' => $user->business->id,
                    'name' => $user->business->name,
                    'business_code' => $user->business->business_code,
                ] : null,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'consents' => [
                'privacy_policy_accepted_at' => $user->privacy_policy_accepted_at?->toIso8601String(),
                'privacy_policy_version' => $user->privacy_policy_version,
                'ai_profile_consent' => $user->ai_profile_consent,
                'ai_profile_consented_at' => $user->ai_profile_consented_at?->toIso8601String(),
                'ai_profile_consent_withdrawn_at' => $user->ai_profile_consent_withdrawn_at?->toIso8601String(),
                'ai_profile_consent_version' => $user->ai_profile_consent_version,
            ],
            'clients' => $clients,
            'client_cases' => $clientCases,
            'chat_sessions' => $chatSessions,
            'standalone_chats' => $standaloneChats,
            'questionnaire_responses' => $questionnaireResponses,
            'skill_assessment_exams' => $skillExams,
            'coaching_requests' => $coachingRequests,
            'coaching_bookings' => $coachingBookings,
            'subscriptions' => $subscriptions,
            'book_access_logs' => $bookAccessLogs,
        ];
    }

    protected function eraseOrAnonymizeCoachingRecords(int $userId): void
    {
        if (Schema::hasTable('coaching_bookings')) {
            $paidStatuses = ['paid', 'refunded'];

            $unpaidBookingIds = CoachingBooking::where('user_id', $userId)
                ->whereNotIn('payment_status', $paidStatuses)
                ->pluck('id');

            if ($unpaidBookingIds->isNotEmpty()) {
                if (Schema::hasTable('coaching_payments')) {
                    CoachingPayment::whereIn('coaching_booking_id', $unpaidBookingIds)->delete();
                }
                CoachingBooking::whereIn('id', $unpaidBookingIds)->delete();
            }

            // Retain paid/refunded accounting rows (Art. 17(3)(b)) without personal linkage or request cascade risk
            $paidBookingIds = CoachingBooking::where('user_id', $userId)
                ->whereIn('payment_status', $paidStatuses)
                ->pluck('id');

            if ($paidBookingIds->isNotEmpty()) {
                CoachingBooking::whereIn('id', $paidBookingIds)->update([
                    'user_id' => null,
                    'coaching_request_id' => null,
                ]);
            }
        }

        if (Schema::hasTable('coaching_payments')) {
            CoachingPayment::where('user_id', $userId)
                ->whereNotIn('status', ['paid', 'refunded'])
                ->delete();

            CoachingPayment::where('user_id', $userId)->update([
                'user_id' => null,
                'checkout_url' => null,
                'raw_payload' => null,
            ]);
        }

        if (Schema::hasTable('coaching_requests')) {
            CoachingRequest::where('user_id', $userId)->delete();
        }
    }
}
