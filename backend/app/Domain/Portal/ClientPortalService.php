<?php

namespace App\Domain\Portal;

use App\Domain\Finance\ProjectFinanceService;
use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRateSnapshot;
use App\Domain\Money\Money;
use App\Domain\MoneyMap\MoneyMapService;
use App\Models\Advance;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Project;

/**
 * Contrato de solo lectura del portal del cliente (CU-16) y de los enlaces
 * públicos revocables (CU-15).
 *
 * Nunca incluye `budget_lines`, tarifas por persona ni horas individuales
 * cuando el gestor no habilitó `show_rates_to_client` (RN-21). Los importes se
 * muestran en la divisa elegida usando el snapshot de cada movimiento (RN-12).
 */
final class ClientPortalService
{
    public function __construct(
        private readonly ProjectFinanceService $finance,
        private readonly MoneyMapService $moneyMap,
    ) {
        //
    }

    /** @return array<string, mixed> */
    public function build(
        Project $project,
        Currency $display,
        ExchangeRateSnapshot $currentFx,
        bool $includeRates,
    ): array {
        $project->loadMissing(['client', 'manager', 'advances', 'invoices', 'expenses']);

        $map = $this->moneyMap->build(
            $project,
            $display,
            $currentFx,
            $includeRates,
            ! $includeRates,
        );

        $base = Currency::fromCode((string) ($project->base_currency ?: Currency::base()->value));

        return [
            'project' => [
                'id' => $project->getKey(),
                'code' => $project->code,
                'name' => $project->name,
                'description' => $project->description,
                'base_currency' => $base->value,
                'display_currency' => $display->value,
                'start_date' => $project->start_date,
                'end_date' => $project->end_date,
                'status' => $project->status,
                'show_rates_to_client' => (bool) $project->show_rates_to_client,
                'client' => $project->client ? [
                    'id' => $project->client->getKey(),
                    'name' => $project->client->name,
                ] : null,
                'manager' => $project->manager ? [
                    'id' => $project->manager->getKey(),
                    'name' => $project->manager->name,
                ] : null,
            ],
            'can_see_rates' => $includeRates,
            'fx' => $currentFx->toArray(),
            'financial' => $this->finance->summary($project, $display, $currentFx),
            'money_map' => $map,
            'advances' => $project->advances
                ->sortByDesc('movement_date')
                ->values()
                ->map(fn (Advance $advance): array => $this->advance($advance, $display))
                ->all(),
            'invoices' => $project->invoices
                ->sortByDesc('movement_date')
                ->values()
                ->map(fn (Invoice $invoice): array => $this->invoice($invoice, $display))
                ->all(),
            'expenses' => $project->expenses
                ->sortByDesc('movement_date')
                ->values()
                ->map(fn (Expense $expense): array => $this->expense($expense, $display))
                ->all(),
            'extras' => $this->extras($project, $base, $display, $currentFx),
            'team' => $includeRates
                ? array_values(array_filter(
                    $map['nodes'],
                    static fn (array $node): bool => in_array($node['kind'], ['person', 'people'], true),
                ))
                : [],
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function advance(Advance $advance, Currency $display): array
    {
        return [
            'id' => $advance->getKey(),
            'concept' => $advance->concept,
            'reference' => $advance->reference,
            'amount' => (string) $advance->amount,
            'amount_cents' => (int) $advance->amount_cents,
            'currency' => $advance->currency,
            'movement_date' => $advance->movement_date,
            'display' => $this->display($advance->base_amount_cents, $advance->base_currency, $this->snapshot($advance), $display),
            'created_at' => $advance->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function invoice(Invoice $invoice, Currency $display): array
    {
        return [
            'id' => $invoice->getKey(),
            'folio' => $invoice->folio,
            'concept' => $invoice->concept,
            'status' => $invoice->status,
            'amount' => (string) $invoice->amount,
            'amount_cents' => (int) $invoice->amount_cents,
            'currency' => $invoice->currency,
            'movement_date' => $invoice->movement_date,
            'display' => $this->display($invoice->base_amount_cents, $invoice->base_currency, $this->snapshot($invoice), $display),
            'cancellation_reason' => $invoice->cancellation_reason,
            'cancelled_at' => $invoice->cancelled_at?->toIso8601String(),
            'created_at' => $invoice->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function expense(Expense $expense, Currency $display): array
    {
        return [
            'id' => $expense->getKey(),
            'concept' => $expense->concept,
            'category' => $expense->category,
            'category_label' => self::expenseLabel((string) $expense->category),
            'supplier' => $expense->supplier,
            'amount' => (string) $expense->amount,
            'amount_cents' => (int) $expense->amount_cents,
            'currency' => $expense->currency,
            'movement_date' => $expense->movement_date,
            'display' => $this->display($expense->base_amount_cents, $expense->base_currency, $this->snapshot($expense), $display),
            'created_at' => $expense->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extras(
        Project $project,
        Currency $base,
        Currency $display,
        ExchangeRateSnapshot $currentFx,
    ): array {
        $result = [];

        foreach ($project->budget['extras'] ?? [] as $extra) {
            if (! is_array($extra)) {
                continue;
            }

            $amount = $currentFx->convert(
                Money::fromCents((int) ($extra['amount_cents'] ?? 0), $base),
                $display,
            );

            $result[] = [
                'code' => $extra['code'] ?? null,
                'name' => $extra['name'] ?? null,
                'percent' => (int) ($extra['percent'] ?? 0),
                'type' => $extra['type'] ?? null,
                'applies_to' => $extra['applies_to'] ?? null,
                'active' => (bool) ($extra['active'] ?? false),
                'amount_cents' => $amount->cents,
                'amount' => $amount->format(),
                'currency' => $display->value,
            ];
        }

        return $result;
    }

    /** @return array{currency:string,amount_cents:int,amount:string} */
    private function display(
        int $baseCents,
        string $baseCurrency,
        ExchangeRateSnapshot $snapshot,
        Currency $display,
    ): array {
        $converted = $snapshot->convert(
            Money::fromCents($baseCents, Currency::fromCode($baseCurrency)),
            $display,
        );

        return [
            'currency' => $display->value,
            'amount_cents' => $converted->cents,
            'amount' => $converted->format(),
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(Advance|Invoice|Expense $movement): ExchangeRateSnapshot
    {
        return ExchangeRateSnapshot::fromArray([
            'rates' => $movement->fx_rates,
            'date' => $movement->fx_date,
            'source' => $movement->fx_source,
            'fetched_at' => $movement->fx_fetched_at,
        ]);
    }

    private static function expenseLabel(string $category): string
    {
        return match ($category) {
            Expense::CATEGORY_HERRAMIENTAS => 'Herramientas',
            Expense::CATEGORY_INFRAESTRUCTURA => 'Infraestructura',
            Expense::CATEGORY_LICENCIAS => 'Licencias',
            Expense::CATEGORY_HONORARIOS => 'Honorarios',
            default => 'Otros gastos',
        };
    }
}
