<?php

namespace Tests\Feature\Phase5;

use App\Domain\Audit\AuditLogger;
use App\Models\Advance;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Mockery;
use RuntimeException;
use Tests\Feature\Phase4\InteractsWithFinance;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_los_movimientos_financieros_generan_bitacora_con_usuario_antes_y_despues(): void
    {
        $project = $this->demoProject();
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

        $invoiceId = $invoice->json('data.id');
        $folio = $invoice->json('data.folio');

        $this->postJson("/api/v1/projects/{$id}/invoices/{$invoiceId}/cancel", [
            'reason' => 'Concepto duplicado',
        ])->assertOk();

        $this->postJson("/api/v1/projects/{$id}/expenses", [
            'concept' => 'Licencia de monitoreo',
            'category' => 'licencias',
            'amount' => '500.00',
            'currency' => 'EUR',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        $extras = DemoSeeder::plannedExtras();
        foreach ($extras as &$extra) {
            if ($extra['code'] === 'riesgo_tecnologico') {
                $extra['active'] = false;
            }
        }
        unset($extra);

        $this->putJson("/api/v1/projects/{$id}/extras", ['extras' => $extras])->assertOk();

        $logs = AuditLog::where('project_id', (string) $id)->get()->keyBy('action');

        $this->assertCount(5, $logs);

        $advance = $logs->get(AuditLog::ACTION_ADVANCE_CREATED);
        $this->assertNotNull($advance);
        $this->assertSame(AuditLog::TYPE_ADVANCE, $advance->auditable_type);
        $this->assertSame('DEP-001', $advance->auditable_label);
        $this->assertSame('Gestor de Proyectos', $advance->user_name);
        $this->assertSame('gestor@goomaps.local', $advance->user_email);
        $this->assertNull($advance->before);
        $this->assertSame(100000, $advance->amount_cents);
        $this->assertSame('USD', $advance->currency);
        $this->assertSame(2000000, $advance->base_amount_cents);
        $this->assertSame('20.00000000', $advance->fx_rates['USD']);
        $this->assertSame('USD', $advance->after['currency']);
        $this->assertSame('20.00000000', $advance->after['fx_rates']['USD']);

        $issued = $logs->get(AuditLog::ACTION_INVOICE_ISSUED);
        $this->assertNotNull($issued);
        $this->assertSame($folio, $issued->auditable_label);
        $this->assertNull($issued->before);
        $this->assertSame('emitida', $issued->after['status']);

        $cancelled = $logs->get(AuditLog::ACTION_INVOICE_CANCELLED);
        $this->assertNotNull($cancelled);
        $this->assertSame('emitida', $cancelled->before['status']);
        $this->assertSame('cancelada', $cancelled->after['status']);
        $this->assertSame('Concepto duplicado', $cancelled->after['cancellation_reason']);
        $this->assertSame('1.00000000', $cancelled->fx_rates['MXN']);

        $expense = $logs->get(AuditLog::ACTION_EXPENSE_CREATED);
        $this->assertNotNull($expense);
        $this->assertSame(AuditLog::TYPE_EXPENSE, $expense->auditable_type);
        $this->assertSame('EUR', $expense->currency);
        $this->assertSame('25.00000000', $expense->fx_rates['EUR']);
        $this->assertSame('licencias', $expense->after['category']);

        $extrasLog = $logs->get(AuditLog::ACTION_EXTRAS_UPDATED);
        $this->assertNotNull($extrasLog);
        $this->assertSame(AuditLog::TYPE_PROJECT, $extrasLog->auditable_type);
        $this->assertSame(34231600, $extrasLog->before['budget']['total_cents']);
        $this->assertSame(32915000, $extrasLog->after['budget']['total_cents']);

        $this->getJson("/api/v1/projects/{$id}/audit")
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonFragment([
                'action' => AuditLog::ACTION_ADVANCE_CREATED,
                'action_label' => 'Anticipo registrado',
            ]);
    }

    public function test_la_bitacora_se_puede_filtrar_por_accion_fecha_y_limite(): void
    {
        $project = $this->demoProject();
        $id = $project->getKey();

        $this->postJson("/api/v1/projects/{$id}/advances", [
            'concept' => 'Anticipo',
            'amount' => '100.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        $this->postJson("/api/v1/projects/{$id}/expenses", [
            'concept' => 'Hosting',
            'category' => 'infraestructura',
            'amount' => '200.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        $this->getJson("/api/v1/projects/{$id}/audit?action=advance.created")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', AuditLog::ACTION_ADVANCE_CREATED);

        $today = now()->toDateString();
        $this->getJson("/api/v1/projects/{$id}/audit?from={$today}&to={$today}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $tomorrow = now()->addDay()->toDateString();
        $this->getJson("/api/v1/projects/{$id}/audit?from={$tomorrow}")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/v1/projects/{$id}/audit?limit=1")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/v1/projects/{$id}/audit?action=desconocida")
            ->assertStatus(422)
            ->assertJsonValidationErrors('action');
    }

    public function test_la_bitacora_no_tiene_endpoints_de_edicion_ni_borrado_y_el_modelo_es_inmutable(): void
    {
        $project = $this->demoProject();
        $id = $project->getKey();

        $this->postJson("/api/v1/projects/{$id}/advances", [
            'concept' => 'Anticipo',
            'amount' => '100.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        /** @var AuditLog $log */
        $log = AuditLog::firstOrFail();

        try {
            $log->update(['summary' => 'Texto alterado']);
            $this->fail('La bitácora no debió permitir actualizaciones.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('inmutable', $exception->getMessage());
        }

        try {
            $log->delete();
            $this->fail('La bitácora no debió permitir borrados.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('inmutable', $exception->getMessage());
        }

        $this->putJson("/api/v1/projects/{$id}/audit/{$log->getKey()}", [])->assertNotFound();
        $this->deleteJson("/api/v1/projects/{$id}/audit/{$log->getKey()}")->assertNotFound();
        $this->postJson("/api/v1/projects/{$id}/audit", [])->assertStatus(405);
    }

    public function test_la_bitacora_solo_la_consultan_admin_y_el_gestor_del_proyecto(): void
    {
        $project = $this->demoProject();
        $id = $project->getKey();

        $this->postJson("/api/v1/projects/{$id}/advances", [
            'concept' => 'Anticipo',
            'amount' => '100.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        Sanctum::actingAs($this->cliente());
        $this->getJson("/api/v1/projects/{$id}/audit")->assertForbidden();

        /** @var User $otro */
        $otro = User::factory()->gestor()->create();
        Sanctum::actingAs($otro);
        $this->getJson("/api/v1/projects/{$id}/audit")->assertForbidden();

        /** @var User $admin */
        $admin = User::where('email', 'admin@goomaps.local')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/projects/{$id}/audit")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/projects/{$id}/audit")->assertUnauthorized();
    }

    public function test_si_la_bitacora_falla_se_revierte_el_movimiento_en_la_misma_transaccion(): void
    {
        $project = $this->demoProject();

        $logger = Mockery::mock(AuditLogger::class);
        $logger->shouldReceive('movementCreated')
            ->once()
            ->andThrow(new RuntimeException('Bitácora no disponible'));

        $this->app->instance(AuditLogger::class, $logger);

        $this->postJson("/api/v1/projects/{$project->getKey()}/advances", [
            'concept' => 'Anticipo atómico',
            'amount' => '100.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertStatus(500);

        $this->assertSame(0, Advance::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_una_operacion_invalida_no_deja_bitacora_ni_movimiento(): void
    {
        $project = $this->demoProject();

        $this->postJson("/api/v1/projects/{$project->getKey()}/invoices", [
            'concept' => 'Excede saldo',
            'amount' => '999999.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertStatus(422)->assertJsonValidationErrors('amount');

        $this->assertSame(0, AuditLog::count());
    }
}
