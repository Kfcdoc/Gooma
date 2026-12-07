<?php

namespace App\Domain\Audit;

use App\Domain\Costs\BudgetCalculator;
use App\Models\Advance;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Escribe las entradas de la bitácora (RN-16).
 *
 * Se invoca siempre dentro de la misma transacción de MongoDB que crea o
 * modifica el movimiento financiero. Si la bitácora falla, el movimiento se
 * revierte y la API no confirma una operación sin rastro auditable.
 */
class AuditLogger
{
    public function movementCreated(
        Project $project,
        string $action,
        Advance|Invoice|Expense $movement,
        ?string $summary = null,
    ): AuditLog {
        return $this->record(
            $project,
            $action,
            $movement,
            null,
            $this->snapshot($movement),
            $summary,
        );
    }

    /**
     * @param  array<string, mixed>  $before
     */
    public function movementCancelled(
        Project $project,
        Invoice $invoice,
        array $before,
        ?string $summary = null,
    ): AuditLog {
        return $this->record(
            $project,
            AuditLog::ACTION_INVOICE_CANCELLED,
            $invoice,
            $before,
            $this->snapshot($invoice),
            $summary,
        );
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function extrasUpdated(Project $project, array $before, array $after): AuditLog
    {
        return $this->record(
            $project,
            AuditLog::ACTION_EXTRAS_UPDATED,
            null,
            $before,
            $after,
            'Extras y presupuesto del proyecto actualizados.',
        );
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        Project $project,
        string $action,
        ?Model $movement,
        ?array $before,
        ?array $after,
        ?string $summary = null,
    ): AuditLog {
        /** @var User|null $user */
        $user = auth()->user();

        $data = [
            'user_id' => $user?->getKey(),
            'user_name' => $user?->name ?? 'Sistema',
            'user_email' => $user?->email,
            'action' => $action,
            'auditable_type' => $movement !== null ? $this->typeOf($movement) : AuditLog::TYPE_PROJECT,
            'auditable_id' => $movement !== null ? (string) $movement->getKey() : (string) $project->getKey(),
            'auditable_label' => $movement !== null ? $this->labelOf($movement) : $project->code,
            'summary' => $summary,
            'before' => $before,
            'after' => $after,
        ];

        if ($movement !== null) {
            $data += $this->financialData($movement);
        }

        return $project->auditLogs()->create($data);
    }

    /**
     * Instantánea legible y completa del movimiento para "valor anterior" y
     * "valor nuevo". Incluye importe, divisa y snapshot de tipos de cambio.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Advance|Invoice|Expense $movement): array
    {
        $base = [
            'id' => (string) $movement->getKey(),
            'amount_cents' => (int) $movement->amount_cents,
            'amount' => BudgetCalculator::format((int) $movement->amount_cents),
            'currency' => (string) $movement->currency,
            'base_amount_cents' => (int) $movement->base_amount_cents,
            'base_amount' => BudgetCalculator::format((int) $movement->base_amount_cents),
            'base_currency' => (string) $movement->base_currency,
            'movement_date' => (string) $movement->movement_date,
            'fx_rates' => $movement->fx_rates,
            'fx_date' => $movement->fx_date,
            'fx_source' => $movement->fx_source,
        ];

        if ($movement instanceof Advance) {
            return $base + [
                'concept' => $movement->concept,
                'reference' => $movement->reference,
                'applied_cents' => (int) $movement->applied_cents,
                'notes' => $movement->notes,
            ];
        }

        if ($movement instanceof Invoice) {
            return $base + [
                'folio' => $movement->folio,
                'concept' => $movement->concept,
                'status' => $movement->status,
                'cancellation_reason' => $movement->cancellation_reason,
                'cancelled_at' => $movement->cancelled_at?->toIso8601String(),
                'notes' => $movement->notes,
            ];
        }

        return $base + [
            'concept' => $movement->concept,
            'category' => $movement->category,
            'supplier' => $movement->supplier,
            'iva_creditable' => (bool) $movement->iva_creditable,
            'affects_margin' => (bool) $movement->affects_margin,
            'notes' => $movement->notes,
        ];
    }

    /** @return array<string, mixed> */
    private function financialData(Advance|Invoice|Expense $movement): array
    {
        return [
            'amount_cents' => (int) $movement->amount_cents,
            'currency' => (string) $movement->currency,
            'base_amount_cents' => (int) $movement->base_amount_cents,
            'base_currency' => (string) $movement->base_currency,
            'movement_date' => (string) $movement->movement_date,
            'fx_rates' => $movement->fx_rates,
            'fx_source' => $movement->fx_source,
            'fx_date' => $movement->fx_date,
            'fx_fetched_at' => $movement->fx_fetched_at,
        ];
    }

    private function typeOf(Advance|Invoice|Expense $movement): string
    {
        return match (true) {
            $movement instanceof Advance => AuditLog::TYPE_ADVANCE,
            $movement instanceof Invoice => AuditLog::TYPE_INVOICE,
            default => AuditLog::TYPE_EXPENSE,
        };
    }

    private function labelOf(Advance|Invoice|Expense $movement): string
    {
        if ($movement instanceof Invoice) {
            return (string) $movement->folio;
        }

        if ($movement instanceof Advance) {
            return (string) ($movement->reference ?: $movement->concept);
        }

        return (string) $movement->concept;
    }
}
