<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\ProjectFinanceService;
use App\Http\Requests\Finance\CancelInvoiceRequest;
use App\Http\Requests\Finance\StoreInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Project;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** CU-09: emitir y cancelar facturas; nunca editar una emitida (RN-07/RN-09). */
class InvoiceController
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

        $query = $project->invoices()->orderByDesc('movement_date');

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if (in_array($status, Invoice::STATUSES, true)) {
                $query->where('status', $status);
            }
        }

        return InvoiceResource::collection($query->get());
    }

    public function store(StoreInvoiceRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validated();
        $fx = $this->exchangeRates->snapshotFor((string) $data['movement_date']);
        $invoice = $this->finance->issueInvoice($project, $data, $fx);

        return (new InvoiceResource($invoice))->response()->setStatusCode(201);
    }

    public function show(Project $project, string $invoice): InvoiceResource
    {
        Gate::authorize('view', $project);

        return new InvoiceResource($project->invoices()->whereKey($invoice)->firstOrFail());
    }

    public function cancel(
        CancelInvoiceRequest $request,
        Project $project,
        string $invoice,
    ): InvoiceResource {
        Gate::authorize('update', $project);

        $model = $project->invoices()->whereKey($invoice)->firstOrFail();
        $cancelled = $this->finance->cancelInvoice($model, $request->validated('reason'));

        return new InvoiceResource($cancelled);
    }
}
