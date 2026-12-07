<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Carga los datos demo solo cuando la base está vacía.
 *
 * El entrypoint de Docker lo ejecuta en cada arranque para que un
 * `docker compose up --build` desde cero quede listo sin pasos manuales.
 * Si ya existen usuarios, no toca nada: así un reinicio no borra cambios
 * hechos sobre el proyecto demo.
 */
class SeedDemoData extends Command
{
    protected $signature = 'goomaps:seed-demo
                            {--force : Ejecuta el seeder aunque ya existan usuarios}';

    protected $description = 'Carga el catálogo, usuarios y proyecto demo si la base está vacía (idempotente)';

    public function handle(): int
    {
        if (! $this->option('force') && User::query()->exists()) {
            $this->info('La base ya tiene usuarios; se omite el seeder demo.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--force' => true]);
        $this->info('Catálogo, usuarios y proyecto demo cargados.');

        return self::SUCCESS;
    }
}
