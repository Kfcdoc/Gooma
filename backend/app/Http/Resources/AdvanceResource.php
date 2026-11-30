<?php

namespace App\Http\Resources;

use App\Domain\Costs\BudgetCalculator;
use App\Http\Resources\Concerns\FormatsDisplayCurrency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Anticipo con el tipo de cambio congelado y su vista en otra divisa. */
class AdvanceResource extends JsonResource
{
    use FormatsDisplayCurrency;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $fx = [
            'rates' => $this->fx_rates,
            'date' => $this->fx_date,
            'source' => $this->fx_source,
            'fetched_at' => $this->fx_fetched_at,
        ];

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'concept' => $this->concept,
            'reference' => $this->reference,
            'amount_cents' => (int) $this->amount_cents,
            'amount' => BudgetCalculator::format((int) $this->amount_cents),
            'currency' => $this->currency,
            'base_amount_cents' => (int) $this->base_amount_cents,
            'base_currency' => $this->base_currency,
            'movement_date' => $this->movement_date,
            'fx' => [
                'rate' => $this->fx_rates[$this->currency] ?? null,
                'date' => $this->fx_date,
                'source' => $this->fx_source,
                'fetched_at' => $this->fx_fetched_at,
                'rates' => $this->fx_rates,
            ],
            'display' => $this->displayAmount(
                $request,
                (int) $this->base_amount_cents,
                (string) $this->base_currency,
                $fx,
            ),
            'applied_cents' => (int) $this->applied_cents,
            'applied_at' => $this->applied_at?->toIso8601String(),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
