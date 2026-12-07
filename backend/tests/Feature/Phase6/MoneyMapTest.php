<?php

namespace Tests\Feature\Phase6;

use App\Domain\Money\ExchangeRateSnapshot;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Phase4\InteractsWithFinance;
use Tests\TestCase;

class MoneyMapTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_el_mapa_tiene_tres_columnas_y_flujos_proporcionales_al_presupuesto_rn22_rn23(): void
    {
        $project = $this->demoProject();

        $response = $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")
            ->assertOk()
            ->assertJsonPath('data.columns.0.key', 'client')
            ->assertJsonPath('data.columns.1.key', 'project')
            ->assertJsonPath('data.columns.2.key', 'destinations')
            ->assertJsonPath('data.can_see_rates', true)
            ->assertJsonPath('data.totals.currency', 'MXN')
            ->assertJsonPath('data.totals.total_cents', 34231600)
            ->assertJsonPath('data.totals.people_cents', 22700000)
            ->assertJsonPath('data.totals.taxes_cents', 4721600)
            ->assertJsonPath('data.totals.extras_cents', 6810000)
            ->assertJsonPath('data.totals.reserve_cents', 0);

        $nodes = collect($response->json('data.nodes'))->keyBy('id');
        $links = collect($response->json('data.links'));

        $this->assertSame(0, $nodes->first()['column']);
        $this->assertSame('client', $nodes->first()['kind']);
        $this->assertSame(1, $nodes->get('project:'.$project->getKey())['column']);

        $people = $nodes->filter(fn (array $node): bool => $node['kind'] === 'person');
        $this->assertCount(6, $people);
        $this->assertTrue($people->every(fn (array $node): bool => $node['column'] === 2));
        $this->assertTrue($people->every(fn (array $node): bool => $node['rate'] !== null));

        $linksTotal = $links
            ->filter(fn (array $link): bool => $link['source'] === 'client:'.$project->client_id)
            ->sum('value_cents');
        $this->assertSame(34231600, $linksTotal);

        $destinationLinks = $links
            ->filter(fn (array $link): bool => $link['source'] === 'project:'.$project->getKey());
        $this->assertSame(34231600, $destinationLinks->sum('value_cents'));

        // RN-23: el grosor es proporcional al monto de cada enlace.
        $backend = $people->firstWhere('name', 'Desarrollador backend');
        $this->assertSame(8000000, $backend['amount_cents']);
        $this->assertSame('80000.00', $backend['amount']);
        $this->assertSame('200.00', $backend['hours']);
        $this->assertSame('400.00', $backend['rate']);
    }

    public function test_el_mapa_convierte_a_la_divisa_elegida_con_la_tasa_vigente_rn12(): void
    {
        $project = $this->demoProject();

        $this->getJson("/api/v1/projects/{$project->getKey()}/money-map?currency=USD")
            ->assertOk()
            ->assertJsonPath('data.totals.currency', 'USD')
            ->assertJsonPath('data.totals.total_cents', 1711580)
            ->assertJsonPath('data.totals.people_cents', 1135000)
            ->assertJsonPath('data.totals.taxes_cents', 236080);

        $this->getJson("/api/v1/projects/{$project->getKey()}/money-map?currency=GBP")
            ->assertStatus(422)
            ->assertJsonValidationErrors('currency');
    }

    public function test_los_gastos_usan_su_snapshot_y_el_cliente_no_ve_tarifas_individuales_rn21(): void
    {
        $project = $this->demoProject();

        $this->postJson("/api/v1/projects/{$project->getKey()}/expenses", [
            'concept' => 'Licencia de monitoreo',
            'category' => 'licencias',
            'amount' => '100.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        // La tasa vigente cambia, pero el gasto conserva su snapshot de 20 MXN/USD.
        Cache::put(
            'fx:snapshot:'.now()->toDateString(),
            ExchangeRateSnapshot::fromRates(
                ['MXN' => '1', 'USD' => '30', 'EUR' => '25'],
                now()->toDateString(),
                'api',
            )->toArray(),
            now()->addHour(),
        );

        $map = $this->getJson("/api/v1/projects/{$project->getKey()}/money-map?currency=USD")
            ->assertOk()
            ->json('data');

        $tools = collect($map['nodes'])->firstWhere('kind', 'tool');
        $this->assertNotNull($tools);
        $this->assertSame(10000, $tools['amount_cents']);
        $this->assertSame('100.00', $tools['amount']);

        Sanctum::actingAs($this->cliente());
        $clientMap = $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")
            ->assertOk()
            ->assertJsonPath('data.can_see_rates', false)
            ->json('data');

        $people = collect($clientMap['nodes'])->filter(
            fn (array $node): bool => in_array($node['kind'], ['person', 'people'], true),
        );
        $this->assertCount(1, $people);
        $this->assertSame('Equipo del proyecto', $people->first()['name']);
        $this->assertNull($people->first()['rate']);
        $this->assertNull($people->first()['rate_cents']);

        // El gestor puede habilitar tarifas para el cliente (RN-21).
        $project->update(['show_rates_to_client' => true]);
        $enabled = $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")
            ->assertOk()
            ->assertJsonPath('data.can_see_rates', true)
            ->json('data');

        $this->assertCount(6, collect($enabled['nodes'])->where('kind', 'person'));
    }

    public function test_con_horas_reales_el_presupuesto_no_ejercido_aparece_como_reserva(): void
    {
        $project = $this->demoProject();
        $role = Role::where('code', Role::CODE_BACKEND)->firstOrFail();
        $member = $project->teamMembers()->create([
            'name' => 'Ana Backend',
            'role_id' => $role->getKey(),
        ]);

        $this->postJson("/api/v1/projects/{$project->getKey()}/hours", [
            'team_member_id' => $member->getKey(),
            'work_date' => '2026-11-25',
            'hours' => 2.5,
            'description' => 'Modelo de datos',
        ])->assertCreated();

        $this->postJson("/api/v1/projects/{$project->getKey()}/expenses", [
            'concept' => 'Servidor de pruebas',
            'category' => 'infraestructura',
            'amount' => '100.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        $map = $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")
            ->assertOk()
            ->json('data');

        // 2.5 h × 400 MXN = 1,000.00; gasto 100 USD × 20 = 2,000.00.
        $this->assertSame(100000, $map['totals']['people_cents']);
        $this->assertSame(200000, $map['totals']['tools_cents']);
        $this->assertSame(22400000, $map['totals']['reserve_cents']);
        $this->assertSame(34231600, $map['totals']['total_cents']);

        $person = collect($map['nodes'])->firstWhere('kind', 'person');
        $this->assertSame('Ana Backend', $person['name']);
        $this->assertSame('2.50', $person['hours']);
        $this->assertSame('400.00', $person['rate']);

        $reserve = collect($map['nodes'])->firstWhere('kind', 'reserve');
        $this->assertSame(22400000, $reserve['amount_cents']);
    }

    public function test_el_mapa_respeta_permisos_y_autenticacion(): void
    {
        $project = $this->demoProject();

        $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")->assertOk();

        /** @var User $otro */
        $otro = User::factory()->gestor()->create();
        Sanctum::actingAs($otro);
        $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")->assertUnauthorized();
    }

    public function test_sin_horas_ni_presupuesto_el_mapa_queda_vacio_pero_estable(): void
    {
        $project = Project::create([
            'code' => 'VACIO-2026',
            'name' => 'Proyecto sin presupuesto',
            'client_id' => $this->demoProject()->client_id,
            'manager_id' => $this->gestor()->getKey(),
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);

        $map = $this->getJson("/api/v1/projects/{$project->getKey()}/money-map")
            ->assertOk()
            ->json('data');

        $this->assertSame(0, $map['totals']['total_cents']);
        $this->assertCount(2, $map['nodes']);
        $this->assertCount(1, $map['links']);
    }
}
