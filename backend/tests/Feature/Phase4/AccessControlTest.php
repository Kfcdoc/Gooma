<?php

namespace Tests\Feature\Phase4;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
    }

    public function test_el_cliente_solo_consulta_sus_finanzas_agregadas_rn20_rn21(): void
    {
        $project = $this->demoProject();
        Sanctum::actingAs($this->cliente());

        foreach (['summary', 'extras', 'advances', 'invoices', 'expenses'] as $resource) {
            $this->getJson("/api/v1/projects/{$project->getKey()}/{$resource}")->assertOk();
        }

        $payload = [
            'concept' => 'Intento del cliente',
            'amount' => '10.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ];

        $this->postJson("/api/v1/projects/{$project->getKey()}/advances", $payload)->assertForbidden();
        $this->postJson("/api/v1/projects/{$project->getKey()}/invoices", $payload)->assertForbidden();
        $this->postJson("/api/v1/projects/{$project->getKey()}/expenses", $payload)->assertForbidden();
    }

    public function test_un_gestor_no_opera_proyectos_ajenos_y_un_invitado_no_entra(): void
    {
        $project = $this->demoProject();
        $otro = User::factory()->gestor()->create();
        Sanctum::actingAs($otro);

        $this->getJson("/api/v1/projects/{$project->getKey()}/summary")->assertForbidden();
        $this->postJson("/api/v1/projects/{$project->getKey()}/advances", [
            'concept' => 'Intento ajeno',
            'amount' => '10.00',
            'currency' => 'MXN',
            'movement_date' => '2026-11-25',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/projects/{$project->getKey()}/summary")->assertUnauthorized();
    }
}
