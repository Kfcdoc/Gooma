<?php

namespace Tests\Feature\Phase4;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Tasas deterministas: 1 USD = 20 MXN y 1 EUR = 25 MXN.
 * El proveedor se simula con Http::fake para no depender de internet.
 */
trait InteractsWithFinance
{
    protected function fakeRates(string $date = '2026-11-25'): void
    {
        config(['finance.fx.api_url' => 'https://fx.goomaps.test']);

        Http::preventStrayRequests();
        Http::fake([
            '*' => Http::response([
                'date' => $date,
                'base' => 'MXN',
                'rates' => [
                    'USD' => '0.05',
                    'EUR' => '0.04',
                ],
            ]),
        ]);

        Cache::flush();
    }

    protected function gestor(): User
    {
        /** @var User $user */
        $user = User::where('email', 'gestor@goomaps.local')->firstOrFail();

        return $user;
    }

    protected function cliente(): User
    {
        /** @var User $user */
        $user = User::where('email', 'cliente@goomaps.local')->firstOrFail();

        return $user;
    }

    protected function demoProject(): Project
    {
        /** @var Project $project */
        $project = Project::where('code', 'GOOMAPS-2026')->firstOrFail();

        return $project;
    }
}
