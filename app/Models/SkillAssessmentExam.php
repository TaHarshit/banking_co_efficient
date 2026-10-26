<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SkillAssessmentExam extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'skill_assessment_exam_template_id',
        'skill_assessment_section_id',
        'total_score',
        'max_score',
        'percentage',
        'standard_score',
        'standard_max_score',
        'standard_percentage',
        'bank_score',
        'bank_max_score',
        'bank_percentage',
        'status',
        'started_at',
        'completed_at',
    ];

    protected $appends = [
        'score_scale_5',
        'average_score_5',
        'standard_score_scale_5',
        'bank_score_scale_5',
        'has_bank_questions',
        'section_scores',
    ];

    protected function casts(): array
    {
        return [
            'total_score' => 'decimal:2',
            'max_score' => 'decimal:2',
            'percentage' => 'decimal:2',
            'standard_score' => 'decimal:2',
            'standard_max_score' => 'decimal:2',
            'standard_percentage' => 'decimal:2',
            'bank_score' => 'decimal:2',
            'bank_max_score' => 'decimal:2',
            'bank_percentage' => 'decimal:2',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function examTemplate(): BelongsTo
    {
        return $this->belongsTo(SkillAssessmentExamTemplate::class, 'skill_assessment_exam_template_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(SkillAssessmentSection::class, 'skill_assessment_section_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(SkillAssessmentExamAnswer::class, 'skill_assessment_exam_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isEvaluated(): bool
    {
        return $this->status === 'evaluated';
    }

    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }

    /**
     * Calculate and update the exam score from answers (Dual Scoring Engine)
     * - standard_score / standard_max_score / standard_percentage: Core benchmark questions (business_id IS NULL)
     * - bank_score / bank_max_score / bank_percentage: Bank-specific questions (business_id IS NOT NULL)
     * - total_score / max_score / percentage: Overall combined score
     */
    public function calculateScore(): void
    {
        $answers = $this->answers()->with('question.options')->get();

        $standardScore = 0.0;
        $bankScore = 0.0;
        $hasBankAnswers = false;

        foreach ($answers as $ans) {
            $question = $ans->question;
            $scoreVal = (float) ($ans->score ?? 0);
            if ($question && !is_null($question->business_id)) {
                $bankScore += $scoreVal;
                $hasBankAnswers = true;
            } else {
                $standardScore += $scoreVal;
            }
        }

        $standardMaxScore = 0.0;
        $bankMaxScore = 0.0;
        $hasBankQuestions = $hasBankAnswers;

        // Resolve effective business id (from template ownership, candidate's user profile, or answers)
        $userBusinessId = optional($this->user)->business_id;
        $templateBusinessId = optional($this->examTemplate)->business_id;
        $effectiveBusinessId = $templateBusinessId ?: $userBusinessId;
        if (!$effectiveBusinessId && $this->relationLoaded('answers')) {
            foreach ($this->answers as $ans) {
                if (optional($ans->question)->business_id) {
                    $effectiveBusinessId = $ans->question->business_id;
                    break;
                }
            }
        }

        if ($this->skill_assessment_exam_template_id && $this->examTemplate) {
            $sections = SkillAssessmentSection::where('is_active', true)
                ->where('skill_assessment_exam_template_id', $this->skill_assessment_exam_template_id)
                ->where(function ($q) use ($effectiveBusinessId) {
                    $q->whereNull('business_id');
                    if ($effectiveBusinessId) {
                        $q->orWhere('business_id', $effectiveBusinessId);
                    }
                })
                ->get();

            foreach ($sections as $section) {
                $questions = $section->questions()
                    ->where('is_active', true)
                    ->where(function ($q) use ($effectiveBusinessId) {
                        $q->whereNull('business_id');
                        if ($effectiveBusinessId) {
                            $q->orWhere('business_id', $effectiveBusinessId);
                        }
                    })
                    ->get();

                foreach ($questions as $question) {
                    $qMax = 0.0;
                    if (!$question->isOpenText()) {
                        if ($question->isMultiSelect()) {
                            $qMax = (float) $question->activeOptions()->sum('weightage');
                        } else {
                            $qMax = (float) $question->activeOptions()->max('weightage');
                        }
                    }

                    if (!is_null($question->business_id)) {
                        $bankMaxScore += $qMax;
                        $hasBankQuestions = true;
                    } else {
                        $standardMaxScore += $qMax;
                    }
                }
            }
        } elseif ($this->section) {
            // Backward compatibility: single section exam
            $questions = $this->section->questions()
                ->where('is_active', true)
                ->where(function ($q) use ($effectiveBusinessId) {
                    $q->whereNull('business_id');
                    if ($effectiveBusinessId) {
                        $q->orWhere('business_id', $effectiveBusinessId);
                    }
                })
                ->get();

            foreach ($questions as $question) {
                $qMax = 0.0;
                if (!$question->isOpenText()) {
                    if ($question->isMultiSelect()) {
                        $qMax = (float) $question->activeOptions()->sum('weightage');
                    } else {
                        $qMax = (float) $question->activeOptions()->max('weightage');
                    }
                }

                if (!is_null($question->business_id)) {
                    $bankMaxScore += $qMax;
                    $hasBankQuestions = true;
                } else {
                    $standardMaxScore += $qMax;
                }
            }
        }

        $totalScore = $standardScore + ($hasBankQuestions ? $bankScore : 0.0);
        $maxScore = $standardMaxScore + ($hasBankQuestions ? $bankMaxScore : 0.0);
        $percentage = $maxScore > 0 ? round(($totalScore / $maxScore) * 100, 2) : 0.00;
        $standardPercentage = $standardMaxScore > 0 ? round(($standardScore / $standardMaxScore) * 100, 2) : 0.00;

        $this->total_score = $totalScore;
        $this->max_score = $maxScore;
        $this->percentage = $percentage;
        $this->standard_score = $standardScore;
        $this->standard_max_score = $standardMaxScore;
        $this->standard_percentage = $standardPercentage;

        if ($hasBankQuestions) {
            $this->bank_score = $bankScore;
            $this->bank_max_score = $bankMaxScore;
            $this->bank_percentage = $bankMaxScore > 0 ? round(($bankScore / $bankMaxScore) * 100, 2) : 0.00;
        } else {
            $this->bank_score = null;
            $this->bank_max_score = null;
            $this->bank_percentage = null;
        }

        $this->save();
    }

    /**
     * Get percentage statistics for exams, optionally filtered by business, exam template, and/or exam type
     *
     * Exam type values supported:
     * - 'global' => templates with NULL business_id
     * - 'business' => templates with a non-NULL business_id (optionally restricted to $businessId when provided)
     */
    public static function getPercentageStats(?int $businessId = null, ?int $examTemplateId = null, ?string $examType = null): array
    {
        $query = self::query()
            ->whereIn('status', ['completed', 'evaluated'])
            ->whereIn('id', function($q) {
                $q->selectRaw('MAX(id)')
                   ->from('skill_assessment_exams')
                   ->whereIn('status', ['completed', 'evaluated'])
                   ->groupBy('user_id');
            });

        if ($businessId) {
            $query->whereHas('user', function ($q) use ($businessId) {
                $q->where('business_id', $businessId);
            });
        }

        if ($examTemplateId) {
            $query->where('skill_assessment_exam_template_id', $examTemplateId);
        }

        if ($examType) {
            $query->whereHas('examTemplate', function ($q) use ($examType, $businessId) {
                if ($examType === 'global') {
                    $q->whereNull('business_id');
                } elseif ($examType === 'business') {
                    if ($businessId) {
                        $q->where('business_id', $businessId);
                    } else {
                        $q->whereNotNull('business_id');
                    }
                }
            });
        }

        $exams = $query->get(['percentage']);

        $stats = [
            '0-50' => 0,
            '51-70' => 0,
            '71-90' => 0,
            '91-100' => 0,
        ];

        foreach ($exams as $exam) {
            $p = (float) $exam->percentage;
            if ($p <= 50) {
                $stats['0-50']++;
            } elseif ($p <= 70) {
                $stats['51-70']++;
            } elseif ($p <= 90) {
                $stats['71-90']++;
            } else {
                $stats['91-100']++;
            }
        }

        // dd($query->get());

        return $stats;
    }

    /**
     * Get score mapped on a 1 to 5 scale (1.0 to 5.0 scale where 0% = 1.0 and 100% = 5.0)
     */
    public function getScoreScale5Attribute(): float
    {
        if ((float) $this->max_score <= 0) {
            return 1.00;
        }
        return round(1 + (((float) $this->percentage / 100) * 4), 2);
    }

    /**
     * Get average score on a 0 to 5 scale (proportional score where 100% = 5.0)
     */
    public function getAverageScore5Attribute(): float
    {
        if ((float) $this->max_score <= 0) {
            return 0.00;
        }
        return round((((float) $this->percentage / 100) * 5), 2);
    }

    /**
     * Get standard benchmark score on a 1 to 5 scale
     */
    public function getStandardScoreScale5Attribute(): float
    {
        if ((float) ($this->standard_max_score ?? 0) <= 0) {
            return 1.00;
        }
        return round(1 + (((float) ($this->standard_percentage ?? 0) / 100) * 4), 2);
    }

    /**
     * Get bank-specific score on a 1 to 5 scale (null if no bank questions)
     */
    public function getBankScoreScale5Attribute(): ?float
    {
        if (is_null($this->bank_percentage) || (float) ($this->bank_max_score ?? 0) <= 0) {
            return null;
        }
        return round(1 + (((float) $this->bank_percentage / 100) * 4), 2);
    }

    /**
     * Check if exam contains bank-specific questions
     */
    public function getHasBankQuestionsAttribute(): bool
    {
        return !is_null($this->bank_score) || ((float) ($this->bank_max_score ?? 0) > 0);
    }

    /**
     * Calculate and return section-wise breakdown of scores for this exam
     */
    public function getSectionScores(): array
    {
        $sections = collect();
        $userBusinessId = optional($this->user)->business_id;
        $templateBusinessId = optional($this->examTemplate)->business_id;
        $effectiveBusinessId = $templateBusinessId ?: $userBusinessId;
        if (!$effectiveBusinessId) {
            $firstBankAns = $this->answers()->whereHas('question', function ($q) {
                $q->whereNotNull('business_id');
            })->with('question')->first();
            if ($firstBankAns && $firstBankAns->question) {
                $effectiveBusinessId = $firstBankAns->question->business_id;
            }
        }

        if ($this->skill_assessment_exam_template_id && $this->examTemplate) {
            $sections = SkillAssessmentSection::where('is_active', true)
                ->where('skill_assessment_exam_template_id', $this->skill_assessment_exam_template_id)
                ->where(function ($q) use ($effectiveBusinessId) {
                    $q->whereNull('business_id');
                    if ($effectiveBusinessId) {
                        $q->orWhere('business_id', $effectiveBusinessId);
                    }
                })
                ->orderBy('order')
                ->get();
        } elseif ($this->section) {
            $sections = collect([$this->section]);
        }

        $answers = $this->answers()->with('question')->get();

        $sectionScores = [];

        foreach ($sections as $section) {
            $sectionAnswers = $answers->filter(function ($ans) use ($section) {
                return $ans->question && $ans->question->skill_assessment_section_id == $section->id;
            });

            $totalScore = (float) $sectionAnswers->sum('score');

            $maxScore = (float) $section->questions()
                ->where('is_active', true)
                ->where(function ($q) use ($effectiveBusinessId) {
                    $q->whereNull('business_id');
                    if ($effectiveBusinessId) {
                        $q->orWhere('business_id', $effectiveBusinessId);
                    }
                })
                ->get()
                ->sum(function ($question) {
                    if ($question->isOpenText()) {
                        return 0;
                    }
                    if ($question->isMultiSelect()) {
                        return $question->activeOptions()->sum('weightage') ?? 0;
                    }
                    return $question->activeOptions()->max('weightage') ?? 0;
                });

            $percentage = $maxScore > 0 ? round(($totalScore / $maxScore) * 100, 2) : 0.00;
            $scoreScale5 = $maxScore > 0 ? round(1 + (($percentage / 100) * 4), 2) : 1.00;
            $averageScore5 = $maxScore > 0 ? round(($percentage / 100) * 5, 2) : 0.00;

            $sectionScores[] = [
                'section_id' => $section->id,
                'section_title' => $section->title,
                'is_bank_custom' => !is_null($section->business_id),
                'total_score' => $totalScore,
                'max_score' => $maxScore,
                'percentage' => $percentage,
                'score_scale_5' => $scoreScale5,
                'average_score_5' => $averageScore5,
                'total_questions' => $section->questions()->where('is_active', true)->where(function ($q) use ($effectiveBusinessId) {
                    $q->whereNull('business_id');
                    if ($effectiveBusinessId) {
                        $q->orWhere('business_id', $effectiveBusinessId);
                    }
                })->count(),
                'answered_questions' => $sectionAnswers->count(),
            ];
        }

        return $sectionScores;
    }

    /**
     * Accessor for section_scores attribute
     */
    public function getSectionScoresAttribute(): array
    {
        return $this->getSectionScores();
    }
}
