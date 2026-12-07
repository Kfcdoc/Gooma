<?php

namespace Tests\Feature\Phase5;

use App\Domain\Audit\AuditReportService;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Phase4\InteractsWithFinance;
use Tests\TestCase;

class AuditReportTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_el_reporte_compila_divisa_y_tipo_de_cambio_de_cada_movimiento_rn18(): void
    {
        $project = $this->demoProject();
        $this->createLedger($project);

        /** @var AuditReportService $service */
        $service = $this->app->make(AuditReportService::class);
        $report = $service->build($project);

        $this->assertSame(4, $report['totals']['entries']);
        $this->assertSame(4, $report['totals']['movements']);
        $this->assertSame('GOOMAPS-2026', $report['project']['code']);
        $this->assertSame('Sin límite', $report['range']['from_label']);

        $entries = collect($report['entries'])->keyBy('action');

        $advance = $entries->get(AuditLog::ACTION_ADVANCE_CREATED);
        $this->assertSame('USD', $advance['currency']);
        $this->assertSame('1000.00', $advance['amount']);
        $this->assertSame('20.00000000', $advance['fx_rate']);
        $this->assertSame('MXN', $advance['base_currency']);
        $this->assertSame('20000.00', $advance['base_amount']);
        $this->assertNull($advance['before']);
        $this->assertSame('USD', $advance['after']['currency']);
        $this->assertSame('20.00000000', $advance['after']['fx_rates']['USD']);

        $invoice = $entries->get(AuditLog::ACTION_INVOICE_ISSUED);
        $this->assertSame('MXN', $invoice['currency']);
        $this->assertSame('1.00000000', $invoice['fx_rate']);
        $this->assertSame('Factura emitida', $invoice['action_label']);

        $cancelled = $entries->get(AuditLog::ACTION_INVOICE_CANCELLED);
        $this->assertStringContainsString('Emitida', $cancelled['before_summary']);
        $this->assertStringContainsString('Cancelada', $cancelled['after_summary']);
        $this->assertStringContainsString('Concepto duplicado', $cancelled['after_summary']);

        $expense = $entries->get(AuditLog::ACTION_EXPENSE_CREATED);
        $this->assertSame('EUR', $expense['currency']);
        $this->assertSame('25.00000000', $expense['fx_rate']);
        $this->assertSame('12500.00', $expense['base_amount']);

        $today = now()->toDateString();
        $this->assertCount(4, $service->build($project, $today, $today)['entries']);
        $this->assertCount(0, $service->build($project, now()->addDay()->toDateString())['entries']);
        $this->assertCount(0, $service->build($project, null, now()->subDay()->toDateString())['entries']);
    }

    public function test_el_reporte_se_descarga_en_pdf(): void
    {
        $project = $this->demoProject();
        $this->createLedger($project);

        $response = $this->get("/api/v1/projects/{$project->getKey()}/reports/audit?format=pdf");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_el_reporte_se_descarga_en_excel_con_divisa_y_tc(): void
    {
        $project = $this->demoProject();
        $this->createLedger($project);

        $response = $this->get("/api/v1/projects/{$project->getKey()}/reports/audit?format=excel");

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $response->headers->get('content-type'),
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));

        $base = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $base);

        $rows = IOFactory::load($base->getFile()->getPathname())
            ->getActiveSheet()
            ->toArray();

        $headings = $rows[0];
        $currencyIndex = array_search('Divisa', $headings, true);
        $rateIndex = array_search('Tipo de cambio (MXN por unidad)', $headings, true);
        $amountIndex = array_search('Monto', $headings, true);

        $this->assertNotFalse($currencyIndex);
        $this->assertNotFalse($rateIndex);
        $this->assertNotFalse($amountIndex);

        $usd = collect(array_slice($rows, 1))->firstWhere($currencyIndex, 'USD');
        $this->assertNotNull($usd);
        $this->assertEqualsWithDelta(1000.0, (float) $usd[$amountIndex], 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $usd[$rateIndex], 0.00000001);

        $eur = collect(array_slice($rows, 1))->firstWhere($currencyIndex, 'EUR');
        $this->assertNotNull($eur);
        $this->assertEqualsWithDelta(25.0, (float) $eur[$rateIndex], 0.00000001);
    }

    public function test_el_reporte_respeta_permisos_y_valida_formato_y_rango(): void
    {
        $project = $this->demoProject();
        $this->createLedger($project);
        $id = $project->getKey();

        Sanctum::actingAs($this->cliente());
        $this->getJson("/api/v1/projects/{$id}/reports/audit?format=pdf")->assertForbidden();

        /** @var User $otro */
        $otro = User::factory()->gestor()->create();
        Sanctum::actingAs($otro);
        $this->getJson("/api/v1/projects/{$id}/reports/audit?format=pdf")->assertForbidden();

        /** @var User $admin */
        $admin = User::where('email', 'admin@goomaps.local')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/projects/{$id}/reports/audit?format=pdf")->assertOk();

        $this->getJson("/api/v1/projects/{$id}/reports/audit?format=word")
            ->assertStatus(422)
            ->assertJsonValidationErrors('format');

        $this->getJson("/api/v1/projects/{$id}/reports/audit")
            ->assertStatus(422)
            ->assertJsonValidationErrors('format');

        $this->getJson("/api/v1/projects/{$id}/reports/audit?format=pdf&from=2026-12-10&to=2026-12-01")
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    private function createLedger(Project $project): void
    {
        $id = $project->getKey();

        $this->postJson("/api/v1/projects/{$id}/advances", [
            'concept' => 'Anticipo inicial',
            'reference' => 'DEP-001',
            'amount' => '1000.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        $invoice = $this->postJson("/api/v1/projects/{$id}/invoices", [
            'concept' => 'Factura de avance',
            'amount' => '100000.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-26',
        ])->assertCreated();

        $this->postJson(
            "/api/v1/projects/{$id}/invoices/{$invoice->json('data.id')}/cancel",
            ['reason' => 'Concepto duplicado'],
        )->assertOk();

        $this->postJson("/api/v1/projects/{$id}/expenses", [
            'concept' => 'Licencia de monitoreo',
            'category' => 'licencias',
            'amount' => '500.00',
            'currency' => 'EUR',
            'movement_date' => '2026-11-25',
        ])->assertCreated();
    }
}
