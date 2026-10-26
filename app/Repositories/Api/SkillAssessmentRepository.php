<?php

namespace App\Repositories\Api;

use App\Models\SkillAssessmentExamTemplate;
use App\Models\SkillAssessmentSection;
use App\Models\SkillAssessmentExam;
use App\Models\SkillAssessmentExamAnswer;
use App\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;

class SkillAssessmentRepository extends BaseRepository
{
    /**
     * Specify the model class name
     */
    public function model(): string
    {
        return SkillAssessmentExam::class;
    }

    /**
     * Get all active exam templates (without sections)
     * If businessId is provided, returns business templates if available, otherwise admin templates
     */
    public function getActiveExamTemplates(?int $businessId = null): Collection
    {
        return SkillAssessmentExamTemplate::where('is_active', true)
            ->where(function($query) use ($businessId) {
                $query->whereNull('business_id');
                if ($businessId) {
                    $query->orWhere('business_id', $businessId);
                }
            })
            ->orderBy('order')
            ->get();
    }

    /**
     * Get all active sections with their active questions and options for a specific exam template
     */
    public function getActiveSectionsWithQuestionsForTemplate(int $examTemplateId, ?int $businessId = null): Collection
    {
        // First get the template to check existence
        $template = SkillAssessmentExamTemplate::where('id', $examTemplateId)
            ->where('is_active', true)
            ->first();

        if (!$template) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        // Target business scope: if template belongs to a bank, that takes precedence; otherwise combine standard + user's bank
        $effectiveBusinessId = $template->business_id ?: $businessId;

        return SkillAssessmentSection::where('is_active', true)
            ->where('skill_assessment_exam_template_id', $examTemplateId)
            ->where(function ($query) use ($effectiveBusinessId) {
                $query->whereNull('business_id');
                if ($effectiveBusinessId) {
                    $query->orWhere('business_id', $effectiveBusinessId);
                }
            })
            ->orderBy('order')
            ->with(['questions' => function ($query) use ($effectiveBusinessId) {
                $query->where('is_active', true)
                    ->where(function ($q) use ($effectiveBusinessId) {
                        $q->whereNull('business_id');
                        if ($effectiveBusinessId) {
                            $q->orWhere('business_id', $effectiveBusinessId);
                        }
                    })
                    ->orderBy('order')
                    ->with(['options' => function ($q) {
                        $q->where('is_active', true)->orderBy('order');
                    }]);
            }])
            ->get();
    }

    /**
     * Get an in-progress exam for user and section
     */
    public function getInProgressExam(int $userId, int $sectionId): ?SkillAssessmentExam
    {
        return SkillAssessmentExam::where('user_id', $userId)
            ->where('skill_assessment_section_id', $sectionId)
            ->where('status', 'in_progress')
            ->first();
    }

    /**
     * Create a new exam
     */
    public function createExam(array $data): SkillAssessmentExam
    {
        return SkillAssessmentExam::create($data);
    }

    /**
     * Save an exam answer
     */
    public function saveAnswer(array $data): SkillAssessmentExamAnswer
    {
        return SkillAssessmentExamAnswer::updateOrCreate(
            [
                'skill_assessment_exam_id' => $data['skill_assessment_exam_id'],
                'skill_assessment_question_id' => $data['skill_assessment_question_id'],
            ],
            [
                'text_answer' => $data['text_answer'],
                'selected_option_ids' => $data['selected_option_ids'],
            ]
        );
    }

    /**
     * Get user's exam history
     */
    public function getUserExamHistory(int $userId): Collection
    {
        return SkillAssessmentExam::where('user_id', $userId)
            ->with(['examTemplate', 'section'])
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Get exam with answers
     */
    public function getExamWithAnswers(int $examId): ?SkillAssessmentExam
    {
        return SkillAssessmentExam::with(['section', 'answers.question'])
            ->find($examId);
    }
}
