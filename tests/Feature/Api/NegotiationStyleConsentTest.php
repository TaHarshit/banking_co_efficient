<?php

namespace Tests\Feature\Api;

use App\Classes\Api\PersonalizedExperienceCls;
use App\Classes\Api\UserCls;
use App\Models\Question;
use App\Models\Section;
use App\Models\User;
use App\Models\UserResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NegotiationStyleConsentTest extends TestCase
{
    use RefreshDatabase;

    protected Section $generalSection;
    protected Section $styleSection;
    protected Question $generalQuestion;
    protected Question $styleQuestion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->generalSection = Section::create([
            'title_en' => 'Professional Background',
            'title_fr' => 'Parcours professionnel',
            'order' => 1,
            'is_active' => true,
            'requires_consent' => false,
        ]);

        $this->styleSection = Section::create([
            'title_en' => 'Your negotiation style',
            'title_fr' => 'Votre style de négociation',
            'order' => 2,
            'is_active' => true,
            'requires_consent' => true,
        ]);

        $this->generalQuestion = Question::create([
            'section_id' => $this->generalSection->id,
            'question_type' => Question::TYPE_TEXT_INPUT,
            'question_text_en' => 'Your role',
            'question_text_fr' => 'Votre rôle',
            'order' => 1,
            'is_active' => true,
        ]);

        $this->styleQuestion = Question::create([
            'section_id' => $this->styleSection->id,
            'question_type' => Question::TYPE_TEXT_INPUT,
            'question_text_en' => 'How do you react under pressure?',
            'question_text_fr' => 'Comment réagissez-vous sous pression ?',
            'order' => 1,
            'is_active' => true,
        ]);
    }

    protected function makeUser(array $overrides = []): User
    {
        $suffix = uniqid();

        return User::create(array_merge([
            'name' => 'Test User ' . $suffix,
            'username' => 'user_' . $suffix,
            'email' => "user_{$suffix}@example.com",
            'password' => bcrypt('password'),
            'status' => 'active',
            'user_type' => 2,
        ], $overrides));
    }

    /** @test */
    public function it_returns_localized_intro_notice_and_consent_prompt_in_sections()
    {
        $expCls = app(PersonalizedExperienceCls::class);

        $en = $expCls->GetExperienceData('en');
        $this->assertTrue($en['success']);
        $this->assertStringContainsString('hosted in Switzerland', $en['intro_notice']);
        $this->assertFalse($en['data'][0]['requires_consent']);
        $this->assertNull($en['data'][0]['consent_prompt']);
        $this->assertTrue($en['data'][1]['requires_consent']);
        $this->assertEquals('Your negotiation style', $en['data'][1]['title']);
        $this->assertEquals('Continue', $en['data'][1]['consent_prompt']['continue_button']);
        $this->assertEquals('Skip this part', $en['data'][1]['consent_prompt']['skip_button']);

        $fr = $expCls->GetExperienceData('fr');
        $this->assertStringContainsString('hébergé en Suisse', $fr['intro_notice']);
        $this->assertEquals('Votre style de négociation', $fr['data'][1]['title']);
        $this->assertEquals('Continuer', $fr['data'][1]['consent_prompt']['continue_button']);
        $this->assertEquals('Passer cette partie', $fr['data'][1]['consent_prompt']['skip_button']);
    }

    /** @test */
    public function it_blocks_submitting_negotiation_style_answers_without_consent_and_allows_after_consent()
    {
        $user = $this->makeUser();
        $expCls = app(PersonalizedExperienceCls::class);

        // Submitting general section works without special consent
        $genRes = $expCls->SubmitResponses($user->id, [
            ['question_id' => $this->generalQuestion->id, 'text_value' => 'Senior Banker'],
        ]);
        $this->assertTrue($genRes['success']);

        // Submitting negotiation style without consent is blocked
        $blocked = $expCls->SubmitResponses($user->id, [
            ['question_id' => $this->styleQuestion->id, 'text_value' => 'Analytical'],
        ]);
        $this->assertFalse($blocked['success']);
        $this->assertEquals(403, $blocked['code']);
        $this->assertEquals('CONSENT_REQUIRED', $blocked['error_code']);

        // Grant consent -> timestamps recorded -> submit succeeds -> AI profile includes it
        $consentRes = $expCls->UpdateNegotiationStyleConsent($user, true, 'accept');
        $this->assertTrue($consentRes['success']);
        $this->assertTrue($consentRes['ai_profile_consent']);
        $this->assertNotNull($consentRes['ai_profile_consented_at']);

        $okRes = $expCls->SubmitResponses($user->id, [
            ['question_id' => $this->styleQuestion->id, 'text_value' => 'Analytical'],
        ]);
        $this->assertTrue($okRes['success']);

        $aiProfile = $user->fresh()->getAiBehaviorProfile();
        $this->assertStringContainsString('Senior Banker', $aiProfile);
        $this->assertStringContainsString('Analytical', $aiProfile);
        $this->assertStringNotContainsString($user->email, $aiProfile);
        $this->assertStringNotContainsString($user->name, $aiProfile);
    }

    /** @test */
    public function it_deletes_negotiation_style_answers_and_stops_ai_sending_on_withdrawal()
    {
        $user = $this->makeUser([
            'ai_profile_consent' => true,
            'ai_profile_consented_at' => now()->subDay(),
        ]);

        UserResponse::create([
            'user_id' => $user->id,
            'question_id' => $this->generalQuestion->id,
            'response_type' => UserResponse::TYPE_TEXT,
            'response_value' => 'Corporate Finance',
        ]);
        UserResponse::create([
            'user_id' => $user->id,
            'question_id' => $this->styleQuestion->id,
            'response_type' => UserResponse::TYPE_TEXT,
            'response_value' => 'Collaborative',
        ]);

        $expCls = app(PersonalizedExperienceCls::class);
        $withdrawRes = $expCls->UpdateNegotiationStyleConsent($user, false, 'withdraw');

        $this->assertTrue($withdrawRes['success']);
        $this->assertFalse($withdrawRes['ai_profile_consent']);
        $this->assertNotNull($withdrawRes['ai_profile_consent_withdrawn_at']);
        $this->assertEquals(1, $withdrawRes['deleted_responses_count']);

        // Negotiation style answer deleted, general answer kept
        $this->assertEquals(0, UserResponse::where('user_id', $user->id)->where('question_id', $this->styleQuestion->id)->count());
        $this->assertEquals(1, UserResponse::where('user_id', $user->id)->where('question_id', $this->generalQuestion->id)->count());

        $aiProfile = $user->fresh()->getAiBehaviorProfile();
        $this->assertStringContainsString('Corporate Finance', $aiProfile);
        $this->assertStringNotContainsString('Collaborative', $aiProfile);
    }

    /** @test */
    public function it_prompts_legacy_users_and_never_sends_unconsented_answers_to_ai()
    {
        // Legacy user answered before consent column existed (consent === null)
        $legacyUser = $this->makeUser(['ai_profile_consent' => null]);

        UserResponse::create([
            'user_id' => $legacyUser->id,
            'question_id' => $this->styleQuestion->id,
            'response_type' => UserResponse::TYPE_TEXT,
            'response_value' => 'Assertive',
        ]);

        // Must prompt on login/status AND must NOT send unconsented answer to AI
        $userData = app(UserCls::class)->formatUserData($legacyUser);
        $this->assertTrue($userData['must_prompt_ai_profile_consent']);
        $this->assertStringNotContainsString('Assertive', $legacyUser->getAiBehaviorProfile());

        // If user refuses on next login -> answers are deleted and prompt clears
        $expCls = app(PersonalizedExperienceCls::class);
        $refuse = $expCls->UpdateNegotiationStyleConsent($legacyUser, false, 'refuse');
        $this->assertTrue($refuse['success']);
        $this->assertEquals(1, $refuse['deleted_responses_count']);
        $this->assertFalse($legacyUser->fresh()->mustPromptAiProfileConsent());
        $this->assertNotNull($legacyUser->fresh()->ai_profile_consent_withdrawn_at);
    }
}

