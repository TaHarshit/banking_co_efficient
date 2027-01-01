<?php

namespace Tests\Feature;

use App\Models\BankManager;
use App\Models\Business;
use App\Models\Employee;
use App\Models\SkillAssessmentExam;
use App\Models\SkillAssessmentExamAnswer;
use App\Models\SkillAssessmentExamTemplate;
use App\Models\SkillAssessmentQuestion;
use App\Models\SkillAssessmentQuestionOption;
use App\Models\SkillAssessmentSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BankManagerExamScopingTest extends TestCase
{
    use RefreshDatabase;

    private function createBank(string $name, string $code): Business
    {
        return Business::create([
            'name' => $name,
            'email' => strtolower($code).'@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => $code,
            'status' => 1,
            'user_quota' => 50,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addYear(),
        ]);
    }

    private function actingAsManager(Business $bank, BankManager $manager)
    {
        return $this->actingAs($bank, 'business')->withSession([
            'mfa_verified_business' => true,
            'business_role' => 'manager',
            'manager_id' => $manager->id,
            'manager_name' => $manager->name,
            'manager_email' => $manager->email,
            'manager_department' => $manager->department,
        ]);
    }

    private function actingAsBankAdmin(Business $bank)
    {
        return $this->actingAs($bank, 'business')->withSession([
            'mfa_verified_business' => true,
            'business_role' => 'admin',
            'manager_id' => null,
            'manager_name' => null,
            'manager_email' => null,
            'manager_department' => null,
        ]);
    }

    private function createExamWithAnswers(Business $bank, User $user): array
    {
        $template = SkillAssessmentExamTemplate::create([
            'business_id' => $bank->id,
            'title' => 'Risk Assessment',
            'is_active' => true,
            'order' => 1,
        ]);

        $section = SkillAssessmentSection::create([
            'business_id' => $bank->id,
            'skill_assessment_exam_template_id' => $template->id,
            'title' => 'Credit Risk',
            'is_active' => true,
            'order' => 1,
        ]);

        $mcqQuestion = SkillAssessmentQuestion::create([
            'business_id' => $bank->id,
            'skill_assessment_section_id' => $section->id,
            'question_text' => 'SECRET_MCQ_QUESTION_TEXT',
            'question_type' => 'radio',
            'is_active' => true,
            'order' => 1,
        ]);

        $option = SkillAssessmentQuestionOption::create([
            'skill_assessment_question_id' => $mcqQuestion->id,
            'option_text' => 'SECRET_MCQ_OPTION_TEXT',
            'weightage' => 5,
            'is_correct' => true,
            'is_active' => true,
            'order' => 1,
        ]);

        $openQuestion = SkillAssessmentQuestion::create([
            'business_id' => $bank->id,
            'skill_assessment_section_id' => $section->id,
            'question_text' => 'OPEN_QUESTION_FOR_GRADING',
            'question_type' => 'open_text',
            'is_active' => true,
            'order' => 2,
        ]);

        $exam = SkillAssessmentExam::create([
            'user_id' => $user->id,
            'skill_assessment_exam_template_id' => $template->id,
            'skill_assessment_section_id' => $section->id,
            'total_score' => 5,
            'max_score' => 5,
            'percentage' => 100,
            'status' => 'completed',
            'started_at' => now()->subMinutes(10),
            'completed_at' => now(),
        ]);

        $mcqAnswer = SkillAssessmentExamAnswer::create([
            'skill_assessment_exam_id' => $exam->id,
            'skill_assessment_question_id' => $mcqQuestion->id,
            'selected_option_ids' => [$option->id],
            'score' => 5,
        ]);

        $openAnswer = SkillAssessmentExamAnswer::create([
            'skill_assessment_exam_id' => $exam->id,
            'skill_assessment_question_id' => $openQuestion->id,
            'text_answer' => 'Candidate open text response',
            'score' => 0,
        ]);

        return [$template, $exam, $mcqAnswer, $openAnswer];
    }

    public function test_unassigned_manager_sees_nobody_and_cannot_view_or_score_exams(): void
    {
        $bank = $this->createBank('Bank One', 'BANK1');

        $manager = BankManager::create([
            'business_id' => $bank->id,
            'name' => 'Manager No Dept',
            'email' => 'mgr1@example.com',
            'password' => Hash::make('ManagerPass123456!'),
            'department' => null,
            'status' => 1,
        ]);

        $user = User::factory()->create([
            'business_id' => $bank->id,
            'name' => 'Alice',
            'surname' => 'Smith',
            'email' => 'alice@example.com',
            'department' => 'Lending',
            'status' => 'active',
        ]);

        [, $exam, , $openAnswer] = $this->createExamWithAnswers($bank, $user);

        // ManageExams should not show Alice's exam even with ?all_departments=1
        $res = $this->actingAsManager($bank, $manager)
            ->get(route('business.skill-assessment.exam-results', ['all_departments' => 1]));

        $res->assertStatus(200);
        $res->assertDontSee('alice@example.com');

        // Direct ViewExam & ScoreAnswer must return 403
        $this->actingAsManager($bank, $manager)
            ->get(route('business.skill-assessment.exam-results.view', ['id' => $exam->id]))
            ->assertStatus(403);

        // Manager cannot access admin dashboard or admin pages
        $this->actingAsManager($bank, $manager)
            ->get(route('business.dashboard'))
            ->assertRedirect(route('business.skill-assessment.exam-results'));

        $this->actingAsManager($bank, $manager)
            ->get(route('business.managers'))
            ->assertRedirect(route('business.skill-assessment.exam-results'));

        $this->actingAsManager($bank, $manager)
            ->get(route('business.employees'))
            ->assertRedirect(route('business.skill-assessment.exam-results'));

        $this->actingAsManager($bank, $manager)
            ->postJson(route('business.skill-assessment.exam-results.score'), [
                'answer_id' => $openAnswer->id,
                'score' => 3,
            ])
            ->assertStatus(403);
    }

    public function test_admin_can_assign_employees_and_business_code_users_and_manager_only_sees_open_questions(): void
    {
        $bank = $this->createBank('Bank Two', 'BANK2');
        $otherBank = $this->createBank('Other Bank', 'OTHER');

        $manager = BankManager::create([
            'business_id' => $bank->id,
            'name' => 'Team Lead',
            'email' => 'lead@example.com',
            'password' => Hash::make('ManagerPass123456!'),
            'department' => 'Retail',
            'status' => 1,
        ]);

        // 1) Employee user
        Employee::create([
            'business_id' => $bank->id,
            'name' => 'Emp User',
            'email' => 'empuser@example.com',
            'department' => 'Retail',
        ]);
        $empUser = User::factory()->create([
            'business_id' => $bank->id,
            'name' => 'Emp',
            'surname' => 'User',
            'email' => 'empuser@example.com',
            'status' => 'active',
        ]);

        // 2) Business-code user (no Employee record, no department)
        $codeUser = User::factory()->create([
            'business_id' => $bank->id,
            'name' => 'Code',
            'surname' => 'Joiner',
            'email' => 'codejoiner@example.com',
            'department' => null,
            'status' => 'active',
        ]);

        // 3) Unassigned user in same bank
        $unassignedUser = User::factory()->create([
            'business_id' => $bank->id,
            'name' => 'Unassigned',
            'surname' => 'Person',
            'email' => 'unassigned@example.com',
            'department' => 'Retail', // Same department as manager, but NOT assigned!
            'status' => 'active',
        ]);

        // 4) User in another bank
        $otherBankUser = User::factory()->create([
            'business_id' => $otherBank->id,
            'email' => 'other@example.com',
            'status' => 'active',
        ]);

        [, $empExam, $empMcqAnswer, $empOpenAnswer] = $this->createExamWithAnswers($bank, $empUser);
        [, $codeExam] = $this->createExamWithAnswers($bank, $codeUser);
        [, $unassignedExam] = $this->createExamWithAnswers($bank, $unassignedUser);

        // Bank admin fetches assignable users -> includes both empUser and codeUser
        $this->actingAsBankAdmin($bank)
            ->getJson(route('business.managers.assignments', ['id' => $manager->id]))
            ->assertStatus(200)
            ->assertJsonFragment(['email' => 'empuser@example.com', 'source' => 'employee'])
            ->assertJsonFragment(['email' => 'codejoiner@example.com', 'source' => 'business_code']);

        // Bank admin assigns empUser + codeUser (and attempts to pass otherBankUser, which must be ignored)
        $this->actingAsBankAdmin($bank)
            ->post(route('business.managers.assignments.sync', ['id' => $manager->id]), [
                'user_ids' => [$empUser->id, $codeUser->id, $otherBankUser->id],
            ])
            ->assertRedirect(route('business.managers'));

        $this->assertEqualsCanonicalizing(
            [$empUser->id, $codeUser->id],
            $manager->fresh()->assignedUserIds()
        );

        // Manager sees assigned users' exams, NOT unassigned user's exam
        $listRes = $this->actingAsManager($bank, $manager)
            ->get(route('business.skill-assessment.exam-results'));
        $listRes->assertStatus(200);
        $listRes->assertSee('empuser@example.com');
        $listRes->assertSee('codejoiner@example.com');
        $listRes->assertDontSee('unassigned@example.com');

        // Manager cannot view unassigned user's exam
        $this->actingAsManager($bank, $manager)
            ->get(route('business.skill-assessment.exam-results.view', ['id' => $unassignedExam->id]))
            ->assertStatus(403);

        // Manager views assigned exam: sees open_text question, does NOT see MCQ question/options
        $viewRes = $this->actingAsManager($bank, $manager)
            ->get(route('business.skill-assessment.exam-results.view', ['id' => $empExam->id]));
        $viewRes->assertStatus(200);
        $viewRes->assertSee('OPEN_QUESTION_FOR_GRADING');
        $viewRes->assertSee('Candidate open text response');
        $viewRes->assertDontSee('SECRET_MCQ_QUESTION_TEXT');
        $viewRes->assertDontSee('SECRET_MCQ_OPTION_TEXT');

        // Manager cannot score MCQ answer (403)
        $this->actingAsManager($bank, $manager)
            ->postJson(route('business.skill-assessment.exam-results.score'), [
                'answer_id' => $empMcqAnswer->id,
                'score' => 10,
            ])
            ->assertStatus(403);

        // Manager CAN score open_text answer
        $this->actingAsManager($bank, $manager)
            ->postJson(route('business.skill-assessment.exam-results.score'), [
                'answer_id' => $empOpenAnswer->id,
                'score' => 4,
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        // Bank admin still sees ALL answers (including MCQ)
        $adminView = $this->actingAsBankAdmin($bank)
            ->get(route('business.skill-assessment.exam-results.view', ['id' => $empExam->id]));
        $adminView->assertStatus(200);
        $adminView->assertSee('SECRET_MCQ_QUESTION_TEXT');
        $adminView->assertSee('OPEN_QUESTION_FOR_GRADING');
    }

    public function test_api_returns_localized_pre_exam_visibility_notice(): void
    {
        $bank = $this->createBank('Notice Bank', 'NOTC1');
        $user = User::factory()->create([
            'business_id' => $bank->id,
            'status' => 'active',
        ]);
        [$template] = $this->createExamWithAnswers($bank, $user);

        $platform = explode(',', (string) config('enum.general.Platform'))[0] ?: 'ios';

        // English
        $enRes = $this->actingAs($user, 'api')
            ->withHeaders([
                'api-key' => config('enum.general.Apikey'),
                'platform' => $platform,
                'Accept-Language' => 'en',
            ])
            ->getJson('/api/skill-assessment/exams');
        $enRes->assertStatus(200)
            ->assertJsonPath(
                'visibility_notice',
                "Your score will be visible to your organization's training administrator and to your manager. It is used for training only."
            );

        // French
        $frRes = $this->actingAs($user, 'api')
            ->withHeaders([
                'api-key' => config('enum.general.Apikey'),
                'platform' => $platform,
                'Accept-Language' => 'fr',
            ])
            ->postJson("/api/skill-assessment/start/{$template->id}");
        $frRes->assertStatus(200)
            ->assertJsonPath(
                'visibility_notice',
                "Votre score sera visible par l'administrateur de la formation de votre organisation et par votre responsable. Il sert uniquement à la formation."
            );
    }
}
