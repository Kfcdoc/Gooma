<?php

namespace Tests\Feature\Phase7;

use App\Models\Advance;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Feature\Phase4\InteractsWithFinance;
use Tests\TestCase;

/**
 * Cierre de la fase 7: casos límite de las reglas que sostienen el sistema.
 */
class BusinessRulesTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_rn07_permite_facturar_exactamente_el_saldo_y_bloquea_un_centavo_mas(): void
    {
        $project = $this->demoProject();
        $id = $project->getKey();

        // Anticipo de 1,000 USD = 20,000 MXN aplicados al saldo.
        $this->postJson("/api/v1/projects/{$id}/advances", [
            'concept' => 'Anticipo inicial',
            'amount' => '1000.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        // Saldo facturable: 342,316.00 − 20,000.00 = 322,316.00 MXN.
        $invoice = $this->postJson("/api/v1/projects/{$id}/invoices", [
            'concept' => 'Factura por el saldo exacto',
            'amount' => '322316.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-26',
        ])->assertCreated()
            ->assertJsonPath('data.base_amount_cents', 32231600);

        // Un centavo más ya no cabe en el saldo (RN-07).
        $this->postJson("/api/v1/projects/{$id}/invoices", [
            'concept' => 'Un centavo de más',
            'amount' => '0.01',
            'currency' => 'MXN',
            'movement_date' => '2026-11-26',
        ])->assertStatus(422)->assertJsonValidationErrors('amount');

        // Cancelar libera el saldo sin borrar la factura (RN-09).
        $this->postJson(
            "/api/v1/projects/{$id}/invoices/{$invoice->json('data.id')}/cancel",
            ['reason' => 'Se reemplaza por otra factura'],
        )->assertOk();

        $this->postJson("/api/v1/projects/{$id}/invoices", [
            'concept' => 'Factura de reemplazo',
            'amount' => '1.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-26',
        ])->assertCreated();
    }

    public function test_rn11_el_snapshot_de_fx_no_se_reescribe_en_ningun_movimiento(): void
    {
        $project = $this->demoProject();
        $id = $project->getKey();

        $advanceId = $this->postJson("/api/v1/projects/{$id}/advances", [
            'concept' => 'Anticipo',
            'amount' => '100.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated()->json('data.id');

        $invoiceId = $this->postJson("/api/v1/projects/{$id}/invoices", [
            'concept' => 'Factura',
            'amount' => '100.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertCreated()->json('data.id');

        $expenseId = $this->postJson("/api/v1/projects/{$id}/expenses", [
            'concept' => 'Gasto',
            'category' => 'licencias',
            'amount' => '100.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated()->json('data.id');

        $movements = [
            Advance::whereKey($advanceId)->firstOrFail(),
            Invoice::whereKey($invoiceId)->firstOrFail(),
            Expense::whereKey($expenseId)->firstOrFail(),
        ];

        $mutations = [
            'fx_rates' => ['MXN' => '1', 'USD' => '99', 'EUR' => '99'],
            'amount_cents' => 999999,
            'currency' => 'EUR',
            'movement_date' => '2030-01-01',
        ];

        foreach ($movements as $movement) {
            foreach ($mutations as $field => $value) {
                try {
                    $movement->update([$field => $value]);
                    $this->fail("El campo {$field} debió ser inmutable.");
                } catch (LogicException $exception) {
                    $this->assertStringContainsString('inmutables', $exception->getMessage());
                }
            }

            $movement->refresh();
            $this->assertSame(10000, $movement->amount_cents);

            if ($movement instanceof Invoice) {
                $this->assertSame('1.00000000', $movement->fx_rates['MXN']);
            } else {
                $this->assertSame('20.00000000', $movement->fx_rates['USD']);
            }
        }

        $this->assertSame('USD', $movements[0]->currency);
        $this->assertSame('MXN', $movements[1]->currency);
        $this->assertSame('USD', $movements[2]->currency);
    }

    public function test_el_admin_ve_el_mapa_y_gestiona_enlaces_y_el_cliente_solo_consulta_rn20_rn21(): void
    {
        $project = $this->demoProject();
        $id = $project->getKey();

        Sanctum::actingAs(User::where('email', 'admin@goomaps.local')->firstOrFail());

        $this->getJson("/api/v1/projects/{$id}/money-map")->assertOk();

        $link = $this->postJson("/api/v1/projects/{$id}/share-links", [
            'label' => 'Enlace del administrador',
        ])->assertCreated();

        $this->getJson("/api/v1/projects/{$id}/share-links")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->deleteJson("/api/v1/projects/{$id}/share-links/{$link->json('data.id')}")
            ->assertNoContent();

        Sanctum::actingAs($this->cliente());
        $this->getJson("/api/v1/projects/{$id}/money-map")
            ->assertOk()
            ->assertJsonPath('data.can_see_rates', false);
        $this->getJson("/api/v1/projects/{$id}/share-links")->assertForbidden();
        $this->postJson("/api/v1/projects/{$id}/share-links")->assertForbidden();

        Sanctum::actingAs(User::factory()->gestor()->create());
        $this->getJson("/api/v1/projects/{$id}/money-map")->assertForbidden();
        $this->postJson("/api/v1/projects/{$id}/share-links")->assertForbidden();
    }
}
