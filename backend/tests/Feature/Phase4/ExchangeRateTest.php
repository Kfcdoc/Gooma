<?php

namespace Tests\Feature\Phase4;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExchangeRateTest extends TestCase
{
    use InteractsWithFinance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->fakeRates();
        Sanctum::actingAs($this->gestor());
    }

    public function test_la_tasa_vigente_y_la_conversion_usan_la_api_y_cache(): void
    {
        $this->getJson('/api/v1/fx/current?currency=USD&date=2026-11-25')
            ->assertOk()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.mxn_per_unit', '20.00000000')
            ->assertJsonPath('data.unit_per_mxn', '0.05000000')
            ->assertJsonPath('data.source', 'api');

        $this->getJson('/api/v1/fx/convert?from=USD&to=EUR&amount=100.00&date=2026-11-25')
            ->assertOk()
            ->assertJsonPath('data.converted_cents', 8000)
            ->assertJsonPath('data.converted', '80.00')
            ->assertJsonPath('data.rate', '0.80000000');

        // La misma fecha se sirve desde caché: una sola llamada al proveedor.
        Http::assertSentCount(1);
    }

    public function test_el_respaldo_configurado_se_usa_si_el_proveedor_falla(): void
    {
        config([
            'finance.fx.fallbacks.USD' => '17.50',
            'finance.fx.fallbacks.EUR' => '19.00',
        ]);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('error', 500)]);
        Cache::flush();

        $this->getJson('/api/v1/fx/current?currency=USD&date=2026-11-26')
            ->assertOk()
            ->assertJsonPath('data.mxn_per_unit', '17.50000000')
            ->assertJsonPath('data.source', 'fallback');
    }

    public function test_solo_se_aceptan_mxn_usd_y_eur(): void
    {
        $this->getJson('/api/v1/fx/current?currency=GBP')
            ->assertStatus(422)
            ->assertJsonValidationErrors('currency');

        $this->getJson('/api/v1/fx/convert?from=USD&to=GBP&amount=10.00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }
}
