<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Exchange\ConvertCurrencyRequest;
use App\Http\Requests\Exchange\CurrentExchangeRateRequest;
use App\Http\Resources\ExchangeRateResource;
use App\Services\ExchangeRateService;

/** CU-11: divisa vigente y conversiones con MXN/USD/EUR (RN-10/RN-12). */
class ExchangeRateController
{
    public function __construct(private readonly ExchangeRateService $exchangeRates)
    {
        //
    }

    public function current(CurrentExchangeRateRequest $request): ExchangeRateResource
    {
        $validated = $request->validated();
        $currency = Currency::fromCode((string) $validated['currency']);
        $date = (string) ($validated['date'] ?? now()->toDateString());
        $snapshot = $this->exchangeRates->snapshotFor($date);

        return new ExchangeRateResource([
            'currency' => $currency->value,
            'date' => $snapshot->date,
            'mxn_per_unit' => $snapshot->mxnPerUnit($currency),
            'unit_per_mxn' => $snapshot->rate(Currency::base(), $currency),
            'source' => $snapshot->source,
            'fetched_at' => $snapshot->fetchedAt,
            'rates' => $snapshot->rates,
        ]);
    }

    public function convert(ConvertCurrencyRequest $request): ExchangeRateResource
    {
        $validated = $request->validated();
        $from = Currency::fromCode((string) $validated['from']);
        $to = Currency::fromCode((string) $validated['to']);
        $date = (string) ($validated['date'] ?? now()->toDateString());

        $snapshot = $this->exchangeRates->snapshotFor($date);
        $money = Money::fromDecimal((string) $validated['amount'], $from);
        $converted = $snapshot->convert($money, $to);

        return new ExchangeRateResource([
            'from' => $from->value,
            'to' => $to->value,
            'amount_cents' => $money->cents,
            'amount' => $money->format(),
            'converted_cents' => $converted->cents,
            'converted' => $converted->format(),
            'rate' => $snapshot->rate($from, $to),
            'date' => $snapshot->date,
            'source' => $snapshot->source,
            'rates' => $snapshot->rates,
        ]);
    }
}
