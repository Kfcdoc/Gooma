<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\ProjectFinanceService;
use App\Http\Requests\Finance\StoreExpenseRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Project;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Gastos del proyecto con snapshot de divisa y sin IVA acreditable. */
class ExpenseController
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

        $query = $project->expenses()->orderByDesc('movement_date');

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        return ExpenseResource::collection($query->get());
    }

    public function store(StoreExpenseRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validated();
        $fx = $this->exchangeRates->snapshotFor((string) $data['movement_date']);
        $expense = $this->finance->registerExpense($project, $data, $fx);

        return (new ExpenseResource($expense))->response()->setStatusCode(201);
    }

    public function show(Project $project, string $expense): ExpenseResource
    {
        Gate::authorize('view', $project);

        return new ExpenseResource($project->expenses()->whereKey($expense)->firstOrFail());
    }
}
