<?php

namespace Tests\Feature\Phase7;

use App\Models\Project;
use App\Models\User;
use Tests\TestCase;

/**
 * El entrypoint de Docker ejecuta `goomaps:seed-demo` en cada arranque.
 * Debe sembrar solo una base vacía y no pisar cambios posteriores.
 */
class SeedDemoCommandTest extends TestCase
{
    public function test_el_comando_de_sembrado_solo_carga_datos_si_la_base_esta_vacia(): void
    {
        $this->assertSame(0, User::count());

        $this->artisan('goomaps:seed-demo')->assertSuccessful();
        $this->assertSame(3, User::count());
        $this->assertSame(1, Project::count());

        $project = Project::firstOrFail();
        $project->update(['name' => 'Nombre personalizado']);

        // Un segundo arranque no pisa los cambios del usuario.
        $this->artisan('goomaps:seed-demo')->assertSuccessful();
        $this->assertSame('Nombre personalizado', $project->fresh()->name);

        // --force vuelve a aplicar el seeder idempotente.
        $this->artisan('goomaps:seed-demo', ['--force' => true])->assertSuccessful();
        $this->assertSame('GooMaps — Mapa del Dinero', $project->fresh()->name);
        $this->assertSame(3, User::count());
    }
}
