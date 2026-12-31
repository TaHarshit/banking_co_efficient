<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientCase extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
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
        'can_export_pdf',
        'is_full_profile',
    ];

    protected $casts = [
        'case_details' => 'array',
        'ai_analysis' => 'array',
        'action_plan' => 'array',
        'client_summary' => 'array',
        'can_export_pdf' => 'boolean',
        'is_full_profile' => 'boolean',
    ];

    protected $appends = [
        'analyze_status',
        'plan_status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id', 'client_id')
            ->where('user_id', $this->user_id);
    }

    public function aiJobs()
    {
        return $this->hasMany(AiJob::class, 'case_id');
    }

    public function getAnalyzeStatusAttribute(): string
    {
        $latestJob = $this->aiJobs()->where('job_type', 'analyze_case')->latest()->first();
        if ($latestJob) {
            return $latestJob->status;
        }

        return ! empty($this->ai_analysis) ? 'completed' : 'not_started';
    }

    public function getPlanStatusAttribute(): string
    {
        $latestJob = $this->aiJobs()->where('job_type', 'generate_plan')->latest()->first();
        if ($latestJob) {
            return $latestJob->status;
        }

        return ! empty($this->action_plan) ? 'completed' : 'not_started';
    }
}
