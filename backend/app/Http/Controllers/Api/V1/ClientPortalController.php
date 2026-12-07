<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Currency;
use App\Domain\Portal\ClientPortalService;
use App\Http\Resources\ClientPortalResource;
use App\Models\Project;
use App\Services\ExchangeRateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** CU-16: portal autenticado de solo lectura del cliente (RN-20/RN-21). */
class ClientPortalController
{
    public function __construct(
        private readonly ClientPortalService $portal,
        private readonly ExchangeRateService $exchangeRates,
    ) {
        //
    }

    public function show(Request $request, Project $project): ClientPortalResource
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

        return new ClientPortalResource($this->portal->build(
            $project,
            $display,
            $this->exchangeRates->snapshotFor(now()->toDateString()),
            $includeRates,
        ));
    }
}
