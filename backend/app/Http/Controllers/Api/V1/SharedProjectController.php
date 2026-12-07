<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Currency;
use App\Domain\Portal\ClientPortalService;
use App\Http\Resources\ClientPortalResource;
use App\Models\Project;
use App\Models\ProjectShareLink;
use App\Services\ExchangeRateService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CU-15: consulta pública de solo lectura mediante token revocable. */
class SharedProjectController
{
    public function __construct(
        private readonly ClientPortalService $portal,
        private readonly ExchangeRateService $exchangeRates,
    ) {
        //
    }

    public function __invoke(Request $request, string $token): ClientPortalResource
    {
        $validated = $request->validate([
            'currency' => ['sometimes', 'string', Rule::in(Currency::codes())],
        ]);

        /** @var ProjectShareLink|null $link */
        $link = ProjectShareLink::where('token_hash', hash('sha256', $token))->first();

        if ($link === null || ! $link->isActive()) {
            abort(404, 'El enlace de consulta no existe, expiró o fue revocado.');
        }

        /** @var Project|null $project */
        $project = $link->project;

        if ($project === null) {
            abort(404, 'El proyecto del enlace ya no está disponible.');
        }

        $display = Currency::fromCode(
            (string) ($validated['currency'] ?? $project->base_currency ?? Currency::base()->value),
        );

        $payload = $this->portal->build(
            $project,
            $display,
            $this->exchangeRates->snapshotFor(now()->toDateString()),
            (bool) $project->show_rates_to_client,
        );

        $payload['shared'] = [
            'label' => $link->label,
            'expires_at' => $link->expires_at?->toIso8601String(),
            'created_at' => $link->created_at?->toIso8601String(),
        ];

        return new ClientPortalResource($payload);
    }
}
