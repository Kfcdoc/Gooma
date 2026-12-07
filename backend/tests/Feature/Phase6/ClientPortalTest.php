<?php

namespace Tests\Feature\Phase6;

use App\Models\ProjectShareLink;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Phase4\InteractsWithFinance;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_el_gestor_genera_un_enlace_publico_revocable_y_el_token_no_se_guarda_en_claro_cu15(): void
    {
        $project = $this->demoProject();

        $created = $this->postJson("/api/v1/projects/{$project->getKey()}/share-links", [
            'label' => 'Cliente Constructora',
            'expires_at' => now()->addDays(7)->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('data.label', 'Cliente Constructora')
            ->assertJsonPath('data.is_active', true);

        $token = (string) $created->json('token');
        $this->assertSame(64, strlen($token));
        $this->assertStringContainsString('/portal/'.$token, (string) $created->json('url'));

        /** @var ProjectShareLink $link */
        $link = ProjectShareLink::firstOrFail();
        $this->assertNotSame($token, $link->token_hash);
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertSame(substr($token, 0, 10), $link->token_prefix);

        $list = $this->getJson("/api/v1/projects/{$project->getKey()}/share-links")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.token_prefix', substr($token, 0, 10));

        $this->assertArrayNotHasKey('token', $list->json('data.0'));
        $this->assertArrayNotHasKey('token_hash', $list->json('data.0'));

        // CU-15: el enlace se consulta sin autenticación.
        $this->app['auth']->forgetGuards();

        $portal = $this->getJson('/api/v1/shared/'.$token)
            ->assertOk()
            ->assertJsonPath('data.project.code', 'GOOMAPS-2026')
            ->assertJsonPath('data.can_see_rates', false)
            ->assertJsonPath('data.project.show_rates_to_client', false)
            ->assertJsonPath('data.shared.label', 'Cliente Constructora');

        $payload = $portal->json('data');
        $this->assertArrayNotHasKey('budget_lines', $payload['project']);
        $this->assertArrayNotHasKey('budget_lines', $payload);
        $this->assertSame(34231600, $payload['financial']['planned_total_cents']);
        $this->assertNotEmpty($payload['money_map']['nodes']);
        $this->assertTrue(collect($payload['money_map']['nodes'])->every(
            fn (array $node): bool => $node['rate'] === null,
        ));
    }

    public function test_el_portal_oculta_tarifas_por_persona_salvo_que_el_gestor_lo_habilite_rn21(): void
    {
        $project = $this->demoProject();
        $token = (string) $this->postJson("/api/v1/projects/{$project->getKey()}/share-links")
            ->assertCreated()
            ->json('token');

        $this->app['auth']->forgetGuards();

        $hidden = $this->getJson('/api/v1/shared/'.$token)->assertOk()->json('data');
        $this->assertFalse($hidden['can_see_rates']);
        $this->assertSame(1, collect($hidden['money_map']['nodes'])->whereIn('kind', ['people'])->count());
        $this->assertSame([], $hidden['team']);

        $project->update(['show_rates_to_client' => true]);

        $visible = $this->getJson('/api/v1/shared/'.$token)->assertOk()->json('data');
        $this->assertTrue($visible['can_see_rates']);
        $this->assertCount(6, collect($visible['money_map']['nodes'])->where('kind', 'person'));
        $this->assertNotEmpty($visible['team']);
        $this->assertNotNull(collect($visible['team'])->first()['rate']);
    }

    public function test_el_enlace_se_revoca_y_tambien_expira_cu15(): void
    {
        $project = $this->demoProject();

        $revokedToken = (string) $this->postJson(
            "/api/v1/projects/{$project->getKey()}/share-links",
            ['label' => 'Se revoca'],
        )->assertCreated()->json('token');

        /** @var ProjectShareLink $revoked */
        $revoked = ProjectShareLink::orderByDesc('created_at')->firstOrFail();
        $this->deleteJson("/api/v1/projects/{$project->getKey()}/share-links/{$revoked->getKey()}")
            ->assertNoContent();

        $this->assertNotNull($revoked->fresh()->revoked_at);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/shared/'.$revokedToken)->assertNotFound();

        // Enlace expirado: se guarda ya vencido para probar la validación.
        $expiredToken = 'token-expirado-'.str_repeat('x', 40);
        ProjectShareLink::create([
            'project_id' => $project->getKey(),
            'created_by' => $this->gestor()->getKey(),
            'token_hash' => hash('sha256', $expiredToken),
            'token_prefix' => substr($expiredToken, 0, 10),
            'label' => 'Expirado',
            'expires_at' => Carbon::now()->subDay(),
        ]);

        $this->getJson('/api/v1/shared/'.$expiredToken)->assertNotFound();
        $this->getJson('/api/v1/shared/token-que-no-existe')->assertNotFound();
    }

    public function test_solo_el_gestor_del_proyecto_comparte_y_revoca_enlaces(): void
    {
        $project = $this->demoProject();

        Sanctum::actingAs($this->cliente());
        $this->postJson("/api/v1/projects/{$project->getKey()}/share-links")->assertForbidden();
        $this->getJson("/api/v1/projects/{$project->getKey()}/share-links")->assertForbidden();

        /** @var User $otro */
        $otro = User::factory()->gestor()->create();
        Sanctum::actingAs($otro);
        $this->postJson("/api/v1/projects/{$project->getKey()}/share-links")->assertForbidden();
        $this->getJson("/api/v1/projects/{$project->getKey()}/share-links")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/projects/{$project->getKey()}/share-links")->assertUnauthorized();
    }

    public function test_el_portal_autenticado_del_cliente_es_solo_lectura_y_respeta_su_proyecto_rn20(): void
    {
        $project = $this->demoProject();

        Sanctum::actingAs($this->cliente());
        $this->getJson("/api/v1/projects/{$project->getKey()}/portal")
            ->assertOk()
            ->assertJsonPath('data.project.code', 'GOOMAPS-2026')
            ->assertJsonPath('data.can_see_rates', false);

        $this->postJson("/api/v1/projects/{$project->getKey()}/advances", [
            'concept' => 'Intento',
            'amount' => '10.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertForbidden();

        /** @var User $otro */
        $otro = User::factory()->gestor()->create();
        Sanctum::actingAs($otro);
        $this->getJson("/api/v1/projects/{$project->getKey()}/portal")->assertForbidden();
    }

    public function test_el_portal_incluye_movimientos_y_totales_en_la_divisa_elegida(): void
    {
        $project = $this->demoProject();
        $id = $project->getKey();

        $this->postJson("/api/v1/projects/{$id}/advances", [
            'concept' => 'Anticipo inicial',
            'amount' => '1000.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        $this->postJson("/api/v1/projects/{$id}/expenses", [
            'concept' => 'Licencia',
            'category' => 'licencias',
            'amount' => '100.00',
            'currency' => 'USD',
            'movement_date' => '2026-11-25',
        ])->assertCreated();

        Sanctum::actingAs($this->cliente());
        $portal = $this->getJson("/api/v1/projects/{$id}/portal?currency=USD")
            ->assertOk()
            ->assertJsonPath('data.project.display_currency', 'USD')
            ->json('data');

        $this->assertCount(1, $portal['advances']);
        $this->assertSame('USD', $portal['advances'][0]['display']['currency']);
        $this->assertSame(100000, $portal['advances'][0]['display']['amount_cents']);
        $this->assertCount(1, $portal['expenses']);
        $this->assertSame(10000, $portal['expenses'][0]['display']['amount_cents']);
        $this->assertSame('licencias', $portal['expenses'][0]['category']);
        $this->assertSame('Licencias', $portal['expenses'][0]['category_label']);
        $this->assertNotEmpty($portal['extras']);
        $this->assertArrayNotHasKey('budget_lines', $portal['project']);
    }
}
