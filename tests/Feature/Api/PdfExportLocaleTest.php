<?php

namespace Tests\Feature\Api;

use App\Classes\Api\ClientCaseCls;
use App\General\General;
use App\Models\ClientCase;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class PdfExportLocaleTest extends TestCase
{
    private const FRENCH_SUMMARY = 'Le client est très attentif aux frais et il faut préparer une proposition claire pour la réunion avec des arguments solides sur la valeur du service.';

    private const ENGLISH_SUMMARY = 'The client is very sensitive to fees and you should prepare a clear proposal for the meeting with solid arguments about the value of the service.';

    private ?string $renderedLocale = null;

    protected function setUp(): void
    {
        parent::setUp();

        $user = new User;
        $user->id = 1;
        $this->actingAs($user, 'api');

        View::composer(['pdf.action-plan', 'pdf.client-summary'], function (): void {
            $this->renderedLocale = App::getLocale();
        });
    }

    public function test_plan_export_uses_stored_generation_language_over_request_language(): void
    {
        $this->mockPlanExport(['lang' => 'fr', 'executive_summary' => self::ENGLISH_SUMMARY]);

        $this->exportPlan('en')->assertOk();

        $this->assertSame('fr', $this->renderedLocale);
    }

    public function test_plan_export_detects_french_content_when_language_is_not_stored(): void
    {
        $this->mockPlanExport(['executive_summary' => self::FRENCH_SUMMARY]);

        $this->exportPlan('en')->assertOk();

        $this->assertSame('fr', $this->renderedLocale);
    }

    public function test_plan_export_detects_english_content_when_language_is_not_stored(): void
    {
        $this->mockPlanExport(['executive_summary' => self::ENGLISH_SUMMARY]);

        $this->exportPlan('fr')->assertOk();

        $this->assertSame('en', $this->renderedLocale);
    }

    public function test_plan_export_falls_back_to_request_language_when_content_is_inconclusive(): void
    {
        $this->mockPlanExport(['executive_summary' => 'OK']);

        $this->exportPlan('fr-FR,fr;q=0.9')->assertOk();

        $this->assertSame('fr', $this->renderedLocale);
    }

    public function test_summary_export_uses_stored_generation_language(): void
    {
        $this->mock(ClientCaseCls::class, function ($mock): void {
            $response = General::setResponse('SUCCESS', 'ok');
            $response['data'] = [
                'summary' => ['lang' => 'fr', 'executive_summary' => self::ENGLISH_SUMMARY],
                'client_alias' => 'Acme',
                'client_id' => 'CLI-1',
                'total_cases' => 1,
            ];
            $mock->shouldReceive('GetClientSummaryForExport')->andReturn($response);
        });

        $this->getJson('/api/client-cases/export-summary?client_id=CLI-1', $this->headers('en'))->assertOk();

        $this->assertSame('fr', $this->renderedLocale);
    }

    public function test_action_plan_view_renders_french_labels(): void
    {
        App::setLocale('fr');

        $view = $this->view('pdf.action-plan', [
            'case' => $this->makeCase(),
            'plan' => [
                'executive_summary' => self::FRENCH_SUMMARY,
                'meeting_objectives' => ['Objectif'],
                'action_plan' => [['responsible' => 'Moi']],
                'plan_b' => 'Alternative',
            ],
            'caseImages' => [],
        ]);

        $view->assertSee("Plan d'action de négociation")
            ->assertSee('Résumé exécutif')
            ->assertSee('Objectifs de la réunion')
            ->assertSee('Étape 1')
            ->assertSee('Responsable')
            ->assertSee('Alias du client')
            ->assertDontSee('Executive Summary')
            ->assertDontSee('Negotiation Action Plan');
    }

    public function test_client_summary_view_renders_french_labels(): void
    {
        App::setLocale('fr');

        $view = $this->view('pdf.client-summary', [
            'summary' => [
                'executive_summary' => self::FRENCH_SUMMARY,
                'client_red_flags' => [['risk_level' => 'ÉLEVÉ', 'area' => 'Frais']],
            ],
            'clientAlias' => 'Acme',
            'clientId' => 'CLI-1',
            'totalCases' => 2,
            'generatedAt' => now(),
        ]);

        $view->assertSee('Vue stratégique et synthèse du client')
            ->assertSee('Résumé exécutif')
            ->assertSee('RISQUE ÉLEVÉ')
            ->assertSee('Domaine')
            ->assertDontSee('Executive Summary');
    }

    public function test_client_summary_view_renders_english_labels(): void
    {
        App::setLocale('en');

        $view = $this->view('pdf.client-summary', [
            'summary' => ['executive_summary' => self::ENGLISH_SUMMARY],
            'clientAlias' => 'Acme',
            'clientId' => null,
            'totalCases' => 1,
            'generatedAt' => now(),
        ]);

        $view->assertSee('Client Strategic Overview &amp; Summary', false)
            ->assertSee('Executive Summary');
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function mockPlanExport(array $plan): void
    {
        $case = $this->makeCase();
        $case->action_plan = $plan;

        $this->mock(ClientCaseCls::class, function ($mock) use ($case): void {
            $response = General::setResponse('SUCCESS', 'ok');
            $response['data'] = $case;
            $mock->shouldReceive('GetCasePlanForExport')->andReturn($response);
        });
    }

    private function makeCase(): ClientCase
    {
        $case = new ClientCase([
            'client_alias' => 'Acme',
            'case_reference' => 'REF-1',
            'case_details' => [],
        ]);
        $case->id = 10;
        $case->created_at = now();

        return $case;
    }

    private function exportPlan(string $acceptLanguage): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/client-cases/10/export-plan', $this->headers($acceptLanguage));
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $acceptLanguage): array
    {
        return [
            'api-key' => config('enum.general.Apikey'),
            'platform' => explode(',', config('enum.general.Platform'))[0],
            'Accept-Language' => $acceptLanguage,
        ];
    }
}
