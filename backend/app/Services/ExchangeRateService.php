<?php

namespace App\Services;

use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRateSnapshot;
use App\Domain\Money\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Obtiene el tipo de cambio vigente y lo congela en un snapshot.
 *
 * Frankfurter publica MXN → USD/EUR; GooMaps guarda la inversa (MXN por
 * unidad) porque es la forma en que se muestran las tasas en el proyecto.
 * Si el proveedor falla se usan los respaldos configurados, sin dejar de
 * registrar la fuente del dato en el movimiento.
 */
final class ExchangeRateService
{
    public function snapshotFor(string $date): ExchangeRateSnapshot
    {
        /** @var array<string,mixed> $data */
        $data = Cache::remember(
            'fx:snapshot:'.$date,
            (int) config('finance.fx.cache_ttl'),
            fn (): array => $this->load($date)->toArray(),
        );

        return ExchangeRateSnapshot::fromArray($data);
    }

    public function convert(
        Money $money,
        Currency $target,
        string $date,
    ): Money {
        return $this->snapshotFor($date)->convert($money, $target);
    }

    private function load(string $date): ExchangeRateSnapshot
    {
        $rates = [Currency::base()->value => '1'];

        foreach ([Currency::USD, Currency::EUR] as $currency) {
            $fallback = (string) config("finance.fx.fallbacks.{$currency->value}", '0');

            if (bccomp($fallback, '0', Money::RATE_SCALE) <= 0) {
                throw new \InvalidArgumentException("Respaldo de tipo de cambio inválido para {$currency->value}.");
            }

            $rates[$currency->value] = bcadd($fallback, '0', Money::RATE_SCALE);
        }

        $source = 'fallback';
        $responseDate = $date;

        $apiUrl = (string) config('finance.fx.api_url');

        try {
            // En pruebas la URL vacía fuerza el respaldo determinista.
            if ($apiUrl === '') {
                throw new \RuntimeException('Proveedor de divisas deshabilitado.');
            }

            $url = rtrim($apiUrl, '/').'/'.$date;
            $response = Http::timeout(5)->acceptJson()->get($url, [
                'from' => Currency::base()->value,
                'to' => 'USD,EUR',
            ]);

            if ($response->successful()) {
                /** @var array<string,mixed> $apiRates */
                $apiRates = $response->json('rates', []);
                $fromApi = 0;

                foreach ([Currency::USD, Currency::EUR] as $currency) {
                    $rate = $apiRates[$currency->value] ?? null;

                    if (! is_numeric($rate) || bccomp((string) $rate, '0', Money::RATE_SCALE) <= 0) {
                        continue;
                    }

                    $rates[$currency->value] = bcdiv('1', (string) $rate, Money::RATE_SCALE);
                    $fromApi++;
                }

                if ($fromApi === 2) {
                    $source = 'api';
                    $responseDate = (string) ($response->json('date') ?? $date);
                }
            }
        } catch (Throwable) {
            // El respaldo ya está calculado; el movimiento queda marcado como fallback.
        }

        return ExchangeRateSnapshot::fromRates($rates, $responseDate, $source, now()->toIso8601String());
    }
}
