<?php

namespace App\Domain\Finance;

use App\Domain\Audit\AuditLogger;
use App\Domain\Costs\BudgetCalculator;
use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRateSnapshot;
use App\Domain\Money\Money;
use App\Models\Advance;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Reglas críticas de la fase 4: anticipos, facturas, gastos, extras y divisas.
 *
 * Todo importe se maneja en centavos con BCMath. Cada movimiento guarda el
 * snapshot completo de tasas vigentes en su fecha; ese snapshot nunca se
 * reescribe (RN-11) y es la fuente para reportarlo en otra divisa (RN-12).
 * En la fase 5 cada movimiento escribe su bitácora dentro de la misma
 * transacción (RN-16).
 */
final class ProjectFinanceService
{
    public function __construct(private readonly AuditLogger $audit)
    {
        //
    }

    /** CU-08: registrar anticipo con tasa del día y aplicarlo al saldo. */
    public function registerAdvance(
        Project $project,
        array $data,
        ExchangeRateSnapshot $fx,
    ): Advance {
        $this->assertEditable($project);
        $money = $this->amount($data);

        return DB::transaction(function () use ($project, $data, $fx, $money): Advance {
            $base = $fx->convert($money, $this->baseCurrency($project));

            /** @var Advance $advance */
            $advance = $project->advances()->create([
                'concept' => $data['concept'],
                'reference' => $data['reference'] ?? null,
                'amount_cents' => $money->cents,
                'currency' => $money->currency->value,
                'base_currency' => $base->currency->value,
                'base_amount_cents' => $base->cents,
                'applied_cents' => $base->cents,
                'applied_at' => now(),
                'notes' => $data['notes'] ?? null,
            ] + $this->snapshotData($data, $fx));

            $this->audit->movementCreated(
                $project,
                AuditLog::ACTION_ADVANCE_CREATED,
                $advance,
                "Anticipo «{$advance->concept}» registrado.",
            );

            return $advance;
        });
    }

    /**
     * CU-09: emitir factura sin exceder el saldo facturable (RN-07/RN-08).
     * La factura emitida no se edita; solo puede cancelarse con motivo.
     */
    public function issueInvoice(
        Project $project,
        array $data,
        ExchangeRateSnapshot $fx,
    ): Invoice {
        $this->assertEditable($project);
        $money = $this->amount($data);

        return DB::transaction(function () use ($project, $data, $fx, $money): Invoice {
            $balance = $this->billableBalance($project);

            if ($money->greaterThan($balance)) {
                throw ValidationException::withMessages([
                    'amount' => [
                        'El monto excede el saldo facturable de '.
                        $balance->format().' '.$balance->currency->value.'.',
                    ],
                ]);
            }

            $base = $fx->convert($money, $this->baseCurrency($project));
            $sequence = (int) (Invoice::max('sequence') ?? 0) + 1;

            /** @var Invoice $invoice */
            $invoice = $project->invoices()->create([
                'folio' => sprintf('FAC-%d-%05d', now()->year, $sequence),
                'sequence' => $sequence,
                'concept' => $data['concept'],
                'amount_cents' => $money->cents,
                'currency' => $money->currency->value,
                'base_currency' => $base->currency->value,
                'base_amount_cents' => $base->cents,
                'status' => Invoice::STATUS_EMITIDA,
                'notes' => $data['notes'] ?? null,
            ] + $this->snapshotData($data, $fx));

            $this->audit->movementCreated(
                $project,
                AuditLog::ACTION_INVOICE_ISSUED,
                $invoice,
                "Factura {$invoice->folio} emitida.",
            );

            return $invoice;
        });
    }

    /** RN-09: cancelar con motivo; el tipo de cambio queda intacto. */
    public function cancelInvoice(Invoice $invoice, string $reason): Invoice
    {
        /** @var Project|null $project */
        $project = $invoice->project;
        if ($project !== null) {
            $this->assertEditable($project);
        }

        if (! $invoice->isEmitida()) {
            throw ValidationException::withMessages([
                'invoice' => ['La factura ya estaba cancelada.'],
            ]);
        }

        return DB::transaction(function () use ($invoice, $project, $reason): Invoice {
            $before = $this->audit->snapshot($invoice);

            $invoice->update([
                'status' => Invoice::STATUS_CANCELADA,
                'cancellation_reason' => $reason,
                'cancelled_at' => now(),
            ]);

            /** @var Invoice $fresh */
            $fresh = $invoice->fresh();

            if ($project !== null) {
                $this->audit->movementCancelled(
                    $project,
                    $fresh,
                    $before,
                    "Factura {$fresh->folio} cancelada: {$reason}",
                );
            }

            return $fresh;
        });
    }

    /** Gasto sin IVA acreditable ni efecto en el margen. */
    public function registerExpense(
        Project $project,
        array $data,
        ExchangeRateSnapshot $fx,
    ): Expense {
        $this->assertEditable($project);
        $money = $this->amount($data);

        return DB::transaction(function () use ($project, $data, $fx, $money): Expense {
            $base = $fx->convert($money, $this->baseCurrency($project));

            /** @var Expense $expense */
            $expense = $project->expenses()->create([
                'concept' => $data['concept'],
                'category' => $data['category'],
                'supplier' => $data['supplier'] ?? null,
                'amount_cents' => $money->cents,
                'currency' => $money->currency->value,
                'base_currency' => $base->currency->value,
                'base_amount_cents' => $base->cents,
                'iva_creditable' => false,
                'affects_margin' => false,
                'notes' => $data['notes'] ?? null,
            ] + $this->snapshotData($data, $fx));

            $this->audit->movementCreated(
                $project,
                AuditLog::ACTION_EXPENSE_CREATED,
                $expense,
                "Gasto «{$expense->concept}» registrado.",
            );

            return $expense;
        });
    }

    /**
     * CU-10: configurar extras y recalcular el presupuesto con RN-15.
     * Los extras necesarios no pueden desactivarse ni eliminarse.
     */
    public function updateExtras(Project $project, array $data): Project
    {
        $this->assertEditable($project);

        $extras = $this->normalizeExtras($data['extras'] ?? []);
        $this->assertRequiredExtrasKept($project, $extras);

        $baseCurrency = $this->baseCurrency($project);
        $baseCost = array_key_exists('base_cost', $data)
            ? Money::fromDecimal((string) $data['base_cost'], $baseCurrency)
            : Money::fromCents((int) ($project->budget['base_cost_cents'] ?? 0), $baseCurrency);

        if ($baseCost->isNegative()) {
            throw ValidationException::withMessages([
                'base_cost' => ['El costo base no puede ser negativo.'],
            ]);
        }

        $budget = BudgetCalculator::calculate($baseCost->cents, $extras);
        $budget['currency'] = $baseCurrency->value;
        $budget['calculated_at'] = now()->toIso8601String();
        $before = [
            'extras' => $project->extras ?? [],
            'budget' => $project->budget ?? [],
        ];

        return DB::transaction(function () use ($project, $extras, $budget, $before): Project {
            $project->update([
                'extras' => $extras,
                'budget' => $budget,
            ]);

            /** @var Project $fresh */
            $fresh = $project->fresh();

            $this->audit->extrasUpdated(
                $project,
                $before,
                [
                    'extras' => $fresh->extras ?? [],
                    'budget' => $fresh->budget ?? [],
                ],
            );

            return $fresh;
        });
    }

    /** Saldo facturable: total − anticipos aplicados − facturas emitidas. */
    public function billableBalance(Project $project): Money
    {
        $base = $this->baseCurrency($project);
        $advances = Money::fromCents((int) $project->advances()->sum('applied_cents'), $base);
        $invoices = Money::fromCents(
            (int) $project->invoices()->where('status', Invoice::STATUS_EMITIDA)->sum('base_amount_cents'),
            $base,
        );

        return $this->projectTotal($project)->subtract($advances)->subtract($invoices);
    }

    /**
     * Totales para el Mapa del Dinero y reportes. El presupuesto se convierte
     * con la tasa vigente; cada movimiento usa su propio snapshot (RN-12).
     *
     * @return array<string,mixed>
     */
    public function summary(
        Project $project,
        Currency $display,
        ExchangeRateSnapshot $currentFx,
    ): array {
        $project->loadMissing(['advances', 'invoices', 'expenses']);

        $base = $this->baseCurrency($project);
        $issued = $project->invoices->filter(fn (Invoice $invoice): bool => $invoice->isEmitida());

        $plannedBase = $this->projectTotal($project);
        $advancesBase = Money::fromCents((int) $project->advances->sum('applied_cents'), $base);
        $invoicesBase = Money::fromCents((int) $issued->sum('base_amount_cents'), $base);
        $expensesBase = Money::fromCents((int) $project->expenses->sum('base_amount_cents'), $base);
        $balanceBase = $plannedBase->subtract($advancesBase)->subtract($invoicesBase);

        $plannedDisplay = $currentFx->convert($plannedBase, $display);
        $advancesDisplay = $this->sumInDisplay($project->advances, $base, $display, 'applied_cents');
        $invoicesDisplay = $this->sumInDisplay($issued, $base, $display, 'base_amount_cents');
        $expensesDisplay = $this->sumInDisplay($project->expenses, $base, $display, 'base_amount_cents');
        $balanceDisplay = $plannedDisplay->subtract($advancesDisplay)->subtract($invoicesDisplay);

        return [
            'base_currency' => $base->value,
            'display_currency' => $display->value,
            'planned_total_cents' => $plannedDisplay->cents,
            'planned_total' => $plannedDisplay->format(),
            'applied_advances_cents' => $advancesDisplay->cents,
            'applied_advances' => $advancesDisplay->format(),
            'issued_invoices_cents' => $invoicesDisplay->cents,
            'issued_invoices' => $invoicesDisplay->format(),
            'expenses_cents' => $expensesDisplay->cents,
            'expenses' => $expensesDisplay->format(),
            'billable_balance_cents' => $balanceDisplay->cents,
            'billable_balance' => $balanceDisplay->format(),
            'base_totals' => [
                'planned_total_cents' => $plannedBase->cents,
                'applied_advances_cents' => $advancesBase->cents,
                'issued_invoices_cents' => $invoicesBase->cents,
                'expenses_cents' => $expensesBase->cents,
                'billable_balance_cents' => $balanceBase->cents,
            ],
            'balance_status' => $balanceDisplay->isNegative()
                ? 'a_favor'
                : ($balanceDisplay->cents === 0 ? 'saldo_cero' : 'por_pagar'),
            'fx' => [
                'date' => $currentFx->date,
                'source' => $currentFx->source,
                'rates' => $currentFx->rates,
            ],
            'converted_movements_with_own_fx' => true,
        ];
    }

    /** @return array<string,mixed> */
    public function extrasSummary(Project $project): array
    {
        $baseCurrency = $this->baseCurrency($project);
        $baseCost = (int) ($project->budget['base_cost_cents'] ?? 0);
        $extras = $project->extras ?? [];
        $calculated = BudgetCalculator::calculate($baseCost, $extras);

        return [
            'currency' => $baseCurrency->value,
            'base_cost_cents' => $baseCost,
            'base_cost' => Money::fromCents($baseCost, $baseCurrency)->format(),
            'extras' => $calculated['extras'],
            'extras_cents' => $calculated['extras_cents'],
            'subtotal_cents' => $calculated['subtotal_cents'],
            'tax_cents' => $calculated['tax_cents'],
            'total_cents' => $calculated['total_cents'],
            'total_without_optional_cents' => $calculated['total_without_optional_cents'],
        ];
    }

    private function projectTotal(Project $project): Money
    {
        $cents = (int) ($project->budget['total_cents'] ?? $project->budget_initial_cents ?? 0);

        return Money::fromCents($cents, $this->baseCurrency($project));
    }

    private function baseCurrency(Project $project): Currency
    {
        return Currency::fromCode((string) ($project->base_currency ?: Currency::base()->value));
    }

    private function assertEditable(Project $project): void
    {
        if ($project->status === Project::STATUS_CLOSED) {
            throw ValidationException::withMessages([
                'project' => ['El proyecto está cerrado y no acepta movimientos financieros.'],
            ]);
        }
    }

    /** @param array<string,mixed> $data */
    private function amount(array $data): Money
    {
        try {
            $money = Money::fromDecimal(
                (string) $data['amount'],
                Currency::fromCode((string) $data['currency']),
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['currency' => [$exception->getMessage()]]);
        }

        if (! $money->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => ['El monto debe ser mayor que cero.'],
            ]);
        }

        return $money;
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function snapshotData(array $data, ExchangeRateSnapshot $fx): array
    {
        return [
            'movement_date' => (string) $data['movement_date'],
            'fx_rates' => $fx->rates,
            'fx_source' => $fx->source,
            'fx_date' => $fx->date,
            'fx_fetched_at' => $fx->fetchedAt,
        ];
    }

    /**
     * @param  iterable<Advance|Invoice|Expense>  $movements
     */
    private function sumInDisplay(
        iterable $movements,
        Currency $base,
        Currency $display,
        string $field,
    ): Money {
        $total = Money::zero($display);

        foreach ($movements as $movement) {
            $snapshot = $this->snapshotOf($movement);
            $amount = Money::fromCents((int) $movement->{$field}, $base);
            $total = $total->add($snapshot->convert($amount, $display));
        }

        return $total;
    }

    private function snapshotOf(Advance|Invoice|Expense $movement): ExchangeRateSnapshot
    {
        return ExchangeRateSnapshot::fromArray([
            'rates' => $movement->fx_rates,
            'date' => $movement->fx_date,
            'source' => $movement->fx_source,
            'fetched_at' => $movement->fx_fetched_at,
        ]);
    }

    /**
     * @param  list<mixed>  $extras
     * @return list<array<string,mixed>>
     */
    private function normalizeExtras(array $extras): array
    {
        $normalized = [];
        $codes = [];

        foreach ($extras as $extra) {
            if (! is_array($extra)) {
                throw ValidationException::withMessages([
                    'extras' => ['Cada extra debe ser un objeto válido.'],
                ]);
            }

            $code = (string) ($extra['code'] ?? '');
            $type = (string) ($extra['type'] ?? '');
            $appliesTo = (string) ($extra['applies_to'] ?? BudgetCalculator::BASE_COSTO_BASE);

            if ($code === '' || isset($codes[$code])) {
                throw ValidationException::withMessages([
                    'extras' => ['Los códigos de extras deben ser únicos y no estar vacíos.'],
                ]);
            }

            if (! in_array($type, [BudgetCalculator::EXTRA_NECESARIO, BudgetCalculator::EXTRA_OPCIONAL], true)) {
                throw ValidationException::withMessages([
                    'extras' => ['El tipo debe ser necesario u opcional.'],
                ]);
            }

            if (! in_array($appliesTo, [BudgetCalculator::BASE_COSTO_BASE, BudgetCalculator::BASE_BASE_MAS_EXTRAS], true)) {
                throw ValidationException::withMessages([
                    'extras' => ['La base debe ser costo_base o base_mas_extras.'],
                ]);
            }

            $codes[$code] = true;
            $normalized[] = [
                'code' => $code,
                'name' => (string) ($extra['name'] ?? $code),
                'percent' => (int) ($extra['percent'] ?? 0),
                'type' => $type,
                'applies_to' => $appliesTo,
                'active' => (bool) ($extra['active'] ?? true),
            ];
        }

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'extras' => ['Debe configurarse al menos un extra.'],
            ]);
        }

        return $normalized;
    }

    /**
     * @param  list<array<string,mixed>>  $extras
     */
    private function assertRequiredExtrasKept(Project $project, array $extras): void
    {
        $current = [];

        foreach ($project->extras ?? [] as $extra) {
            if (($extra['type'] ?? null) === BudgetCalculator::EXTRA_NECESARIO) {
                $current[(string) $extra['code']] = $extra;
            }
        }

        foreach ($current as $code => $extra) {
            $candidate = null;

            foreach ($extras as $item) {
                if ($item['code'] === $code) {
                    $candidate = $item;
                    break;
                }
            }

            if ($candidate === null
                || $candidate['type'] !== BudgetCalculator::EXTRA_NECESARIO
                || ! $candidate['active']) {
                throw ValidationException::withMessages([
                    'extras' => ["El extra necesario «{$code}» no puede desactivarse ni eliminarse."],
                ]);
            }
        }
    }
}
