<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Currency;
use App\Domain\MoneyMap\MoneyMapService;
use App\Http\Resources\MoneyMapResource;
use App\Models\Project;
use App\Services\ExchangeRateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** CU-12: datos agregados para el Sankey del Mapa del Dinero (RN-22/RN-23). */
class MoneyMapController
{
    public function __construct(
        private readonly MoneyMapService $moneyMap,
        private readonly ExchangeRateService $exchangeRates,
    ) {
        //
    }

    public function show(Request $request, Project $project): MoneyMapResource
    {
        Gate::authorize('view', $project);

        $validated = $request->validate([
            'currency' => ['sometimes', 'string', Rule::in(Currency::codes())],
        ]);

        $display = Currency::fromCode(
            (string) ($validated['currency'] ?? $project->base_currency ?? Currency::base()->value),
        );

        $user = $request->user();
        $includeRates = $user !== null
            && (! $user->isCliente() || (bool) $project->show_rates_to_client);

        return new MoneyMapResource($this->moneyMap->build(
            $project,
            $display,
            $this->exchangeRates->snapshotFor(now()->toDateString()),
            $includeRates,
            ! $includeRates,
        ));
    }
}
