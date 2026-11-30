<?php

namespace App\Http\Resources\Concerns;

use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRateSnapshot;
use App\Domain\Money\Money;
use Illuminate\Http\Request;

/** Convierte el importe base de un movimiento con el snapshot guardado en él. */
trait FormatsDisplayCurrency
{
    /**
     * @param  array<string,mixed>  $snapshotData
     * @return array{currency:string,amount_cents:int,amount:string}
     */
    protected function displayAmount(
        Request $request,
        int $baseCents,
        string $baseCurrency,
        array $snapshotData,
    ): array {
        $requested = (string) $request->query('currency', '');
        $display = Currency::isSupported($requested)
            ? Currency::fromCode($requested)
            : Currency::fromCode($baseCurrency);

        $converted = ExchangeRateSnapshot::fromArray($snapshotData)
            ->convert(Money::fromCents($baseCents, $baseCurrency), $display);

        return [
            'currency' => $display->value,
            'amount_cents' => $converted->cents,
            'amount' => $converted->format(),
        ];
    }
}
