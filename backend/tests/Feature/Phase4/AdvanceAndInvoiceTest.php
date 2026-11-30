<?php

namespace Tests\Feature\Phase4;

use App\Models\Advance;
use App\Models\Invoice;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class AdvanceAndInvoiceTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_anticipo_congela_tasa_y_la_factura_valida_el_saldo_facturable_rn06_a_rn09(): void
    {
        $project = $this->demoProject();

        $advance = $this->postJson("/api/v1/projects/{$project->getKey()}/advances", [
            'concept' => 'Anticipo inicial',
            'reference' => 'DEP-001',
            'amount' => '1000.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated()
            ->assertJsonPath('data.amount_cents', 100000)
            ->assertJsonPath('data.base_amount_cents', 2000000)
            ->assertJsonPath('data.applied_cents', 2000000)
            ->assertJsonPath('data.fx.rates.USD', '20.00000000')
            ->assertJsonPath('data.fx.rates.EUR', '25.00000000')
            ->assertJsonPath('data.fx.source', 'api');

        $this->assertSame(2000000, Advance::whereKey($advance->json('data.id'))->firstOrFail()->applied_cents);

        $invoice = $this->postJson("/api/v1/projects/{$project->getKey()}/invoices", [
            'concept' => 'Factura de avance',
            'amount' => '100000.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-26',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'emitida')
            ->assertJsonPath('data.editable', false)
            ->assertJsonPath('data.base_amount_cents', 10000000);

        $this->assertStringStartsWith('FAC-', $invoice->json('data.folio'));

        // Total 342,316 − anticipo 20,000 − factura 100,000 = 222,316 MXN.
        $this->postJson("/api/v1/projects/{$project->getKey()}/invoices", [
            'concept' => 'Excede saldo',
            'amount' => '222316.01',
            'currency' => 'MXN',
            'movement_date' => '2026-11-26',
        ])->assertStatus(422)->assertJsonValidationErrors('amount');

        $fxBefore = Invoice::whereKey($invoice->json('data.id'))->firstOrFail()->fx_rates;

        $this->postJson(
            "/api/v1/projects/{$project->getKey()}/invoices/{$invoice->json('data.id')}/cancel",
            ['reason' => 'Se facturó un concepto duplicado'],
        )->assertOk()
            ->assertJsonPath('data.status', 'cancelada')
            ->assertJsonPath('data.cancellation_reason', 'Se facturó un concepto duplicado');

        // Cancelar libera el saldo sin reescribir el tipo de cambio (RN-09/RN-11).
        $this->assertSame($fxBefore, Invoice::whereKey($invoice->json('data.id'))->firstOrFail()->fx_rates);

        $this->getJson("/api/v1/projects/{$project->getKey()}/summary?currency=USD")
            ->assertOk()
            ->assertJsonPath('data.planned_total_cents', 1711580)
            ->assertJsonPath('data.applied_advances_cents', 100000)
            ->assertJsonPath('data.issued_invoices_cents', 0)
            ->assertJsonPath('data.billable_balance_cents', 1611580)
            ->assertJsonPath('data.balance_status', 'por_pagar')
            ->assertJsonPath('data.converted_movements_with_own_fx', true);

        $this->getJson("/api/v1/projects/{$project->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.financial.base_totals.billable_balance_cents', 32231600)
            ->assertJsonPath('data.financial.base_currency', 'MXN');
    }

    public function test_el_snapshot_de_un_movimiento_no_puede_reescribirse(): void
    {
        $project = $this->demoProject();

        $advance = $this->postJson("/api/v1/projects/{$project->getKey()}/advances", [
            'concept' => 'Anticipo',
            'amount' => '100.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        /** @var Advance $model */
        $model = Advance::whereKey($advance->json('data.id'))->firstOrFail();

        try {
            $model->update(['fx_rates' => ['MXN' => '1', 'USD' => '99', 'EUR' => '25']]);
            $this->fail('El snapshot de divisas no debió modificarse.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('inmutables', $exception->getMessage());
        }

        $this->assertSame('20.00000000', $model->fresh()->fx_rates['USD']);
    }

    public function test_valida_divisas_y_montos_de_los_movimientos(): void
    {
        $project = $this->demoProject();

        $this->postJson("/api/v1/projects/{$project->getKey()}/advances", [
            'concept' => 'Divisa inválida',
            'amount' => '100.00',
            'currency' => 'GBP',
            'movement_date' => '2026-11-25',
        ])->assertStatus(422)->assertJsonValidationErrors('currency');

        $this->postJson("/api/v1/projects/{$project->getKey()}/invoices", [
            'concept' => 'Monto inválido',
            'amount' => '0',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertStatus(422)->assertJsonValidationErrors('amount');
    }
}
