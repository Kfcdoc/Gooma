<?php

namespace App\Http\Resources;

use App\Domain\Costs\BudgetCalculator;
use App\Http\Resources\Concerns\FormatsDisplayCurrency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Gasto con snapshot de divisa; sin IVA acreditable ni efecto en margen. */
class ExpenseResource extends JsonResource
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
            'category' => $this->category,
            'supplier' => $this->supplier,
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
            'iva_creditable' => (bool) $this->iva_creditable,
            'affects_margin' => (bool) $this->affects_margin,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
