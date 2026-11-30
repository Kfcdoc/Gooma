<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\ProjectFinanceService;
use App\Http\Requests\Finance\StoreAdvanceRequest;
use App\Http\Resources\AdvanceResource;
use App\Models\Project;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** CU-08: anticipos con tipo de cambio inmutable (RN-06/RN-11). */
class AdvanceController
{
    public function __construct(
        private readonly ProjectFinanceService $finance,
        private readonly ExchangeRateService $exchangeRates,
    ) {
        //
    }

    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return AdvanceResource::collection(
            $project->advances()->orderByDesc('movement_date')->get(),
        );
    }

    public function store(StoreAdvanceRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validated();
        $fx = $this->exchangeRates->snapshotFor((string) $data['movement_date']);
        $advance = $this->finance->registerAdvance($project, $data, $fx);

        return (new AdvanceResource($advance))->response()->setStatusCode(201);
    }

    public function show(Project $project, string $advance): AdvanceResource
    {
        Gate::authorize('view', $project);

        return new AdvanceResource($project->advances()->whereKey($advance)->firstOrFail());
    }
}
