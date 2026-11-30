<?php

namespace App\Http\Resources;

use App\Domain\Costs\BudgetCalculator;
use App\Http\Resources\Concerns\FormatsDisplayCurrency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Factura inmutable: solo emitida o cancelada (RN-09). */
class InvoiceResource extends JsonResource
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
            'folio' => $this->folio,
            'concept' => $this->concept,
            'status' => $this->status,
            'editable' => false,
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
            'cancellation_reason' => $this->cancellation_reason,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
