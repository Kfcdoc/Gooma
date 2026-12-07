<?php

namespace App\Http\Resources;

use App\Domain\Costs\BudgetCalculator;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Entrada inmutable de la bitácora (RN-16/RN-17). */
class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $currency = $this->currency !== null ? (string) $this->currency : null;
        $fxRates = is_array($this->fx_rates) ? $this->fx_rates : [];
        $fxRate = $currency !== null ? ($fxRates[$currency] ?? null) : null;

        return [
            'id' => (string) $this->id,
            'project_id' => $this->project_id,
            'user' => $this->user_id !== null ? [
                'id' => (string) $this->user_id,
                'name' => $this->user_name,
                'email' => $this->user_email,
            ] : null,
            'action' => $this->action,
            'action_label' => AuditLog::labelForAction((string) $this->action),
            'auditable' => [
                'type' => $this->auditable_type,
                'id' => $this->auditable_id,
                'label' => $this->auditable_label,
            ],
            'summary' => $this->summary,
            'amount_cents' => $this->amount_cents !== null ? (int) $this->amount_cents : null,
            'amount' => $this->amount_cents !== null
                ? BudgetCalculator::format((int) $this->amount_cents)
                : null,
            'currency' => $currency,
            'base_amount_cents' => $this->base_amount_cents !== null ? (int) $this->base_amount_cents : null,
            'base_amount' => $this->base_amount_cents !== null
                ? BudgetCalculator::format((int) $this->base_amount_cents)
                : null,
            'base_currency' => $this->base_currency,
            'movement_date' => $this->movement_date,
            'fx' => [
                'rate' => $fxRate !== null ? (string) $fxRate : null,
                'date' => $this->fx_date,
                'source' => $this->fx_source,
                'fetched_at' => $this->fx_fetched_at,
                'rates' => $fxRates,
            ],
            'before' => $this->before,
            'after' => $this->after,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
