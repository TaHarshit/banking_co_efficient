<?php

namespace Tests\Feature;

use App\Models\BankManager;
use App\Models\Business;
use App\Models\CaseStudyQuestion;
use App\Models\ContactUs;
use App\Models\Employee;
use App\Models\Question;
use App\Models\Section;
use App\Models\SkillAssessmentExam;
use App\Models\SkillAssessmentExamAnswer;
use App\Models\SkillAssessmentExamTemplate;
use App\Models\SkillAssessmentQuestion;
use App\Models\SkillAssessmentSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BankIsolationTest extends TestCase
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

    public function test_bank_a_cannot_access_or_modify_bank_b_employees_managers_or_users(): void
    {
        $bankA = $this->createBank('Bank Alpha', 'BANKA');
        $bankB = $this->createBank('Bank Beta', 'BANKB');

        $employeeB = Employee::create([
            'business_id' => $bankB->id,
            'name' => 'Beta Employee',
            'email' => 'empb@example.com',
        ]);

        $managerB = BankManager::create([
            'business_id' => $bankB->id,
            'name' => 'Beta Manager',
            'email' => 'mgrb@example.com',
            'password' => Hash::make('ManagerPass123456!'),
            'status' => 1,
        ]);

        $userB = User::factory()->create([
            'business_id' => $bankB->id,
            'status' => 'pending',
            'user_type' => '2',
        ]);

        $session = ['mfa_verified_business' => true, 'business_role' => 'admin'];

        // Employees: Edit, Update, Delete
        $this->actingAs($bankA, 'business')->withSession($session)
            ->get(route('business.employees.edit', $employeeB->id))
            ->assertRedirect(route('business.employees'));

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.employees.update', $employeeB->id), [
                'name' => 'Hacked',
                'email' => 'empb@example.com',
            ])
            ->assertRedirect(route('business.employees'));
        $this->assertSame('Beta Employee', $employeeB->fresh()->name);

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.employees.delete', $employeeB->id));
        $this->assertDatabaseHas('employees', ['id' => $employeeB->id]);

        // Managers: Update, SendResetLink, ResetMfa, Delete
        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.managers.update', $managerB->id), [
                'name' => 'Hacked Mgr',
                'email' => 'mgrb@example.com',
            ])
            ->assertNotFound();
        $this->assertSame('Beta Manager', $managerB->fresh()->name);

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.managers.send_reset_link', $managerB->id))
            ->assertNotFound();

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.managers.reset_mfa', $managerB->id))
            ->assertNotFound();

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.managers.delete', $managerB->id))
            ->assertNotFound();
        $this->assertDatabaseHas('bank_managers', ['id' => $managerB->id]);

        // Users: Approve, Reject, Remove, BulkAction
        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.users.approve', $userB->id));
        $this->assertEquals('pending', $userB->fresh()->status);

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.users.remove', $userB->id));
        $this->assertEquals($bankB->id, $userB->fresh()->business_id);

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.users.bulkaction'), [
                'action' => 'remove',
                'user_ids' => [$userB->id],
            ]);
        $this->assertEquals($bankB->id, $userB->fresh()->business_id);
    }

    public function test_bank_a_cannot_access_or_score_bank_b_exam_results(): void
    {
        $bankA = $this->createBank('Bank Alpha', 'BANKA2');
        $bankB = $this->createBank('Bank Beta', 'BANKB2');

        $userB = User::factory()->create([
            'business_id' => $bankB->id,
            'status' => 'active',
            'user_type' => '2',
        ]);

        $templateB = SkillAssessmentExamTemplate::create([
            'business_id' => $bankB->id,
            'title' => 'Bank B Exam',
            'is_active' => 1,
            'order' => 1,
        ]);

        $sectionB = SkillAssessmentSection::create([
            'business_id' => $bankB->id,
            'skill_assessment_exam_template_id' => $templateB->id,
            'title' => 'Bank B Section',
            'is_active' => 1,
            'order' => 1,
        ]);

        $questionB = SkillAssessmentQuestion::create([
            'business_id' => $bankB->id,
            'skill_assessment_section_id' => $sectionB->id,
            'question_type' => 'open_text',
            'question_text' => 'Explain strategy',
            'max_score' => 10,
            'is_active' => 1,
            'order' => 1,
        ]);

        $examB = SkillAssessmentExam::create([
            'user_id' => $userB->id,
            'skill_assessment_exam_template_id' => $templateB->id,
            'skill_assessment_section_id' => $sectionB->id,
            'status' => 'completed',
        ]);

        $answerB = SkillAssessmentExamAnswer::create([
            'skill_assessment_exam_id' => $examB->id,
            'skill_assessment_question_id' => $questionB->id,
            'answer_text' => 'Confidential answer',
            'score' => 0,
        ]);

        $session = ['mfa_verified_business' => true, 'business_role' => 'admin'];

        $this->actingAs($bankA, 'business')->withSession($session)
            ->get(route('business.skill-assessment.exam-results.view', $examB->id))
            ->assertNotFound();

        $this->actingAs($bankA, 'business')->withSession($session)
            ->postJson(route('business.skill-assessment.exam-results.score'), [
                'answer_id' => $answerB->id,
                'score' => 5,
            ])
            ->assertNotFound();

        $this->assertEquals(0, $answerB->fresh()->score);
    }

    public function test_bank_a_cannot_overwrite_or_delete_bank_b_sections_questions_policies_or_contacts(): void
    {
        $bankA = $this->createBank('Bank Alpha', 'BANKA3');
        $bankB = $this->createBank('Bank Beta', 'BANKB3');

        $sectionB = Section::create([
            'business_id' => $bankB->id,
            'title_en' => 'Bank B Section',
            'title_fr' => 'Section B',
            'order' => 1,
            'is_active' => 1,
        ]);

        $questionB = Question::create([
            'business_id' => $bankB->id,
            'section_id' => $sectionB->id,
            'question_type' => 'text',
            'question_text_en' => 'Secret Bank B Question',
            'question_text_fr' => 'Question B',
            'order' => 1,
            'is_active' => 1,
        ]);

        $policyB = CaseStudyQuestion::create([
            'business_id' => $bankB->id,
            'section_name' => 'Compliance',
            'section_name_en' => 'Compliance',
            'section_name_fr' => 'Conformité',
            'question_en' => 'Bank B Policy Q',
            'question_fr' => 'Question Politique B',
        ]);

        $contactB = ContactUs::create([
            'business_id' => $bankB->id,
            'name' => 'Beta Contact',
            'email' => 'contactb@example.com',
            'subject' => 'Bank B Inquiry',
            'message' => 'Confidential inquiry',
            'status' => 'pending',
        ]);

        $session = ['mfa_verified_business' => true, 'business_role' => 'admin'];

        // Sections: Edit, Store-by-ID overwrite, Delete
        $this->actingAs($bankA, 'business')->withSession($session)
            ->get(route('business.sections.edit', $sectionB->id))
            ->assertRedirect(route('business.sections'));

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.sections.store'), [
                'id' => $sectionB->id,
                'title_en' => 'Hacked Section',
                'title_fr' => 'Hacked',
            ]);
        $this->assertSame('Bank B Section', $sectionB->fresh()->title_en);
        $this->assertSame($bankB->id, $sectionB->fresh()->business_id);

        // Questions: Store into Bank B's section or overwrite Bank B's question by ID
        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.questions.store', $sectionB->id), [
                'question_type' => 'text',
                'question_text_en' => 'Injected',
                'question_text_fr' => 'Injecté',
            ])
            ->assertNotFound();

        $sectionA = Section::create([
            'business_id' => $bankA->id,
            'title_en' => 'Bank A Section',
            'title_fr' => 'Section A',
            'order' => 1,
            'is_active' => 1,
        ]);

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.questions.store', $sectionA->id), [
                'id' => $questionB->id,
                'question_type' => 'text',
                'question_text_en' => 'Hacked Question',
                'question_text_fr' => 'Hacked',
            ]);
        $this->assertSame('Secret Bank B Question', $questionB->fresh()->question_text_en);
        $this->assertSame($bankB->id, $questionB->fresh()->business_id);

        // Business Policies: Edit, Delete
        $this->actingAs($bankA, 'business')->withSession($session)
            ->get(route('business.policies.edit', $policyB->id))
            ->assertNotFound();

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.policies.destroy', $policyB->id))
            ->assertNotFound();
        $this->assertDatabaseHas('case_study_questions', ['id' => $policyB->id]);

        // Contacts: View, Delete
        $this->actingAs($bankA, 'business')->withSession($session)
            ->get(route('business.contacts.view', $contactB->id))
            ->assertRedirect(route('business.contacts'));

        $this->actingAs($bankA, 'business')->withSession($session)
            ->post(route('business.contacts.delete', $contactB->id));
        $this->assertDatabaseHas('contact_us', ['id' => $contactB->id]);
    }
}
