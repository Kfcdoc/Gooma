<?php

namespace Tests\Feature\Phase4;

use App\Domain\Costs\BudgetCalculator;
use Database\Seeders\DemoSeeder;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpenseAndExtrasTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_el_gasto_congela_divisa_y_no_genera_iva_ni_margen(): void
    {
        $project = $this->demoProject();

        $this->postJson("/api/v1/projects/{$project->getKey()}/expenses", [
            'concept' => 'Licencia de monitoreo',
            'category' => 'licencias',
            'supplier' => 'Proveedor SaaS',
            'amount' => '500.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated()
            ->assertJsonPath('data.amount_cents', 50000)
            ->assertJsonPath('data.base_amount_cents', 1000000)
            ->assertJsonPath('data.base_currency', 'MXN')
            ->assertJsonPath('data.fx.rates.USD', '20.00000000')
            ->assertJsonPath('data.iva_creditable', false)
            ->assertJsonPath('data.affects_margin', false);

        $this->getJson("/api/v1/projects/{$project->getKey()}/expenses?currency=USD")
            ->assertOk()
            ->assertJsonPath('data.0.display.currency', 'USD')
            ->assertJsonPath('data.0.display.amount_cents', 50000)
            ->assertJsonPath('data.0.display.amount', '500.00');

        $this->getJson("/api/v1/projects/{$project->getKey()}/summary?currency=USD")
            ->assertOk()
            ->assertJsonPath('data.expenses_cents', 50000)
            ->assertJsonPath('data.base_totals.expenses_cents', 1000000);

        $this->postJson("/api/v1/projects/{$project->getKey()}/expenses", [
            'concept' => 'Categoría inválida',
            'category' => 'nomina',
            'amount' => '10.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertStatus(422)->assertJsonValidationErrors('category');
    }

    public function test_desactivar_un_extra_opcional_recalcula_el_total_rn13_a_rn15(): void
    {
        $project = $this->demoProject();

        $this->getJson("/api/v1/projects/{$project->getKey()}/extras")
            ->assertOk()
            ->assertJsonPath('data.total_cents', 34231600);

        $extras = DemoSeeder::plannedExtras();
        foreach ($extras as &$extra) {
            if ($extra['code'] === 'riesgo_tecnologico') {
                $extra['active'] = false;
            }
        }
        unset($extra);

        $this->putJson("/api/v1/projects/{$project->getKey()}/extras", ['extras' => $extras])
            ->assertOk()
            ->assertJsonPath('data.total_cents', 32915000)
            ->assertJsonPath('data.tax_cents', 4540000);

        $lines = collect($project->fresh()->extras)->keyBy('code');
        $this->assertFalse($lines->get('riesgo_tecnologico')['active']);
        $this->assertSame(
            BudgetCalculator::BASE_COSTO_BASE,
            $lines->get('margen_ganancia')['applies_to'],
        );

        $this->getJson("/api/v1/projects/{$project->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.totals.planned_total_cents', 32915000)
            ->assertJsonPath('data.financial.planned_total_cents', 32915000);
    }

    public function test_un_extra_necesario_no_puede_desactivarse(): void
    {
        $project = $this->demoProject();

        $extras = DemoSeeder::plannedExtras();
        foreach ($extras as &$extra) {
            if ($extra['code'] === 'imprevistos') {
                $extra['active'] = false;
            }
        }
        unset($extra);

        $this->putJson("/api/v1/projects/{$project->getKey()}/extras", ['extras' => $extras])
            ->assertStatus(422)
            ->assertJsonValidationErrors('extras');

        $this->assertTrue(
            collect($project->fresh()->extras)->keyBy('code')->get('imprevistos')['active'],
        );
    }

    public function test_el_costo_base_puede_configurarse_en_proyectos_nuevos(): void
    {
        $project = $this->demoProject();

        $this->putJson("/api/v1/projects/{$project->getKey()}/extras", [
            'base_cost' => '100000.00',
            'extras' => DemoSeeder::plannedExtras(),
        ])->assertOk()
            ->assertJsonPath('data.base_cost_cents', 10000000)
            ->assertJsonPath('data.total_cents', 15080000);
    }
}
