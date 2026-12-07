<?php

namespace App\Domain\Audit;

use App\Domain\Costs\BudgetCalculator;
use App\Models\AuditLog;
use App\Models\Project;
use Illuminate\Support\Carbon;

/**
 * Compila la bitácora de un proyecto para los reportes de auditoría (RN-18).
 *
 * Cada fila conserva la divisa, el importe y el tipo de cambio congelado del
 * movimiento, además del valor anterior y el nuevo. El rango de fechas se
 * aplica sobre la fecha y hora de la entrada en la bitácora.
 */
final class AuditReportService
{
    /**
     * @return array<string, mixed>
     */
    public function build(Project $project, ?string $from = null, ?string $to = null): array
    {
        $project->loadMissing(['client', 'manager']);

        $query = AuditLog::query()
            ->where('project_id', (string) $project->getKey())
            ->orderBy('created_at');

        if ($from !== null && $from !== '') {
            $query->where('created_at', '>=', Carbon::parse($from)->startOfDay());
        }

        if ($to !== null && $to !== '') {
            $query->where('created_at', '<=', Carbon::parse($to)->endOfDay());
        }

        $entries = $query->get()
            ->map(fn (AuditLog $log): array => $this->row($log))
            ->all();

        $byAction = [];
        foreach ($entries as $entry) {
            $label = (string) $entry['action_label'];
            $byAction[$label] = ($byAction[$label] ?? 0) + 1;
        }

        return [
            'project' => [
                'id' => (string) $project->getKey(),
                'code' => $project->code,
                'name' => $project->name,
                'client' => $project->client?->name,
                'manager' => $project->manager?->name,
                'base_currency' => $project->base_currency,
            ],
            'range' => [
                'from' => $from,
                'to' => $to,
                'from_label' => $this->dateLabel($from),
                'to_label' => $this->dateLabel($to),
            ],
            'generated_at' => now()->toIso8601String(),
            'generated_at_label' => now()->format('d/m/Y H:i'),
            'entries' => $entries,
            'totals' => [
                'entries' => count($entries),
                'movements' => count(array_filter(
                    $entries,
                    static fn (array $entry): bool => $entry['auditable_type'] !== AuditLog::TYPE_PROJECT,
                )),
                'by_action' => $byAction,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function row(AuditLog $log): array
    {
        $currency = $log->currency !== null ? (string) $log->currency : null;
        $fxRates = is_array($log->fx_rates) ? $log->fx_rates : [];
        $fxRate = $currency !== null ? ($fxRates[$currency] ?? null) : null;

        return [
            'id' => (string) $log->getKey(),
            'created_at' => $log->created_at?->toIso8601String(),
            'created_at_label' => $log->created_at?->format('d/m/Y H:i') ?? '—',
            'user_name' => (string) ($log->user_name ?: 'Sistema'),
            'user_email' => $log->user_email,
            'action' => $log->action,
            'action_label' => AuditLog::labelForAction((string) $log->action),
            'auditable_type' => (string) $log->auditable_type,
            'auditable_id' => $log->auditable_id,
            'auditable_label' => $log->auditable_label,
            'summary' => $log->summary,
            'movement_date' => $log->movement_date,
            'currency' => $currency,
            'amount_cents' => $log->amount_cents !== null ? (int) $log->amount_cents : null,
            'amount' => $log->amount_cents !== null
                ? BudgetCalculator::format((int) $log->amount_cents)
                : null,
            'base_currency' => $log->base_currency,
            'base_amount_cents' => $log->base_amount_cents !== null ? (int) $log->base_amount_cents : null,
            'base_amount' => $log->base_amount_cents !== null
                ? BudgetCalculator::format((int) $log->base_amount_cents)
                : null,
            'fx_rate' => $fxRate !== null ? (string) $fxRate : null,
            'fx_date' => $log->fx_date,
            'fx_source' => $log->fx_source,
            'fx_rates' => $fxRates,
            'before' => $log->before,
            'after' => $log->after,
            'before_summary' => $this->snapshotSummary($log->before),
            'after_summary' => $this->snapshotSummary($log->after),
        ];
    }

    /**
     * Resumen humano del "valor anterior" / "valor nuevo" para el PDF.
     *
     * @param  array<string, mixed>|null  $snapshot
     */
    private function snapshotSummary(?array $snapshot): string
    {
        if ($snapshot === null || $snapshot === []) {
            return '—';
        }

        $parts = [];

        if (isset($snapshot['status'])) {
            $parts[] = ucfirst((string) $snapshot['status']);
        }

        if (isset($snapshot['amount'], $snapshot['currency'])) {
            $parts[] = $snapshot['currency'].' '.number_format((float) $snapshot['amount'], 2, '.', ',');
        }

        if (isset($snapshot['currency'], $snapshot['fx_rates'][$snapshot['currency']])) {
            $parts[] = 'TC '.$snapshot['fx_rates'][$snapshot['currency']];
        }

        if (! empty($snapshot['cancellation_reason'])) {
            $parts[] = 'Motivo: '.$snapshot['cancellation_reason'];
        }

        if (isset($snapshot['budget']['total_cents'])) {
            $currency = (string) ($snapshot['budget']['currency'] ?? $snapshot['base_currency'] ?? '');
            $parts[] = 'Total '.trim($currency.' '.BudgetCalculator::format(
                (int) $snapshot['budget']['total_cents'],
            ));
        }

        if ($parts === []) {
            if (isset($snapshot['concept'])) {
                return (string) $snapshot['concept'];
            }

            return 'Registro modificado';
        }

        return implode(' · ', $parts);
    }

    private function dateLabel(?string $date): string
    {
        if ($date === null || $date === '') {
            return 'Sin límite';
        }

        return Carbon::parse($date)->format('d/m/Y');
    }
}
