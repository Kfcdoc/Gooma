<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\ProjectFinanceService;
use App\Domain\Money\Currency;
use App\Http\Resources\ProjectFinanceSummaryResource;
use App\Models\Project;
use App\Services\ExchangeRateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Totales del Mapa del Dinero con la divisa de visualización (RN-12). */
class ProjectFinanceController
{
    public function __construct(
        private readonly ProjectFinanceService $finance,
        private readonly ExchangeRateService $exchangeRates,
    ) {
        //
    }

    public function summary(
        Request $request,
        Project $project,
    ): ProjectFinanceSummaryResource {
        Gate::authorize('view', $project);

        $validated = $request->validate([
            'currency' => ['sometimes', 'string', Rule::in(Currency::codes())],
        ]);

        $display = Currency::fromCode(
            (string) ($validated['currency'] ?? $project->base_currency ?? Currency::base()->value),
        );
        $current = $this->exchangeRates->snapshotFor(now()->toDateString());

        return new ProjectFinanceSummaryResource(
            $this->finance->summary($project, $display, $current),
        );
    }
}
