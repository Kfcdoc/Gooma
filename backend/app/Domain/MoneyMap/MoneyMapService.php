<?php

namespace App\Domain\MoneyMap;

use App\Domain\Costs\HourCost;
use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRateSnapshot;
use App\Domain\Money\Money;
use App\Models\Expense;
use App\Models\Project;
use App\Models\TeamMember;
use App\Models\TimeEntry;

/**
 * Construye los nodos y flujos del Mapa del Dinero (RN-22/RN-23).
 *
 * El mapa siempre tiene tres columnas: cliente → proyecto → destinos. Los
 * importes planeados se convierten con la tasa vigente y los movimientos con
 * el snapshot congelado de cada gasto (RN-12). El grosor de cada flujo es
 * proporcional a su monto en la divisa elegida (RN-23).
 *
 * Cuando hay horas registradas se usan las personas reales; si aún no hay
 * horas se muestra la planeación por rol del presupuesto. Para el cliente,
 * salvo que el gestor habilite `show_rates_to_client`, las personas se
 * agregan en un solo nodo «Equipo» y nunca se envían tarifas individuales
 * (RN-21).
 */
final class MoneyMapService
{
    /** @return array<string, mixed> */
    public function build(
        Project $project,
        Currency $display,
        ExchangeRateSnapshot $currentFx,
        bool $includeRates,
        bool $aggregatePeople,
    ): array {
        $project->loadMissing([
            'client',
            'manager',
            'teamMembers.role',
            'timeEntries.teamMember.role',
            'expenses',
        ]);

        $base = Currency::fromCode((string) ($project->base_currency ?: Currency::base()->value));
        $hasActualHours = $project->timeEntries->isNotEmpty();

        $destinations = [];

        foreach ($this->peopleNodes($project, $base, $display, $currentFx, $includeRates, $aggregatePeople) as $node) {
            $destinations[] = $node;
        }

        foreach ($this->toolNodes($project, $base, $display) as $node) {
            $destinations[] = $node;
        }

        foreach ($this->taxNodes($project, $base, $display, $currentFx) as $node) {
            $destinations[] = $node;
        }

        foreach ($this->extraNodes($project, $base, $display, $currentFx) as $node) {
            $destinations[] = $node;
        }

        $budgetTotal = $currentFx->convert(
            Money::fromCents((int) ($project->budget['total_cents'] ?? $project->budget_initial_cents ?? 0), $base),
            $display,
        );

        if ($hasActualHours) {
            $reserve = $this->reserveNode($destinations, $budgetTotal, $display);
            if ($reserve !== null) {
                $destinations[] = $reserve;
            }
        }

        $total = Money::zero($display);
        foreach ($destinations as $node) {
            $total = $total->add(Money::fromCents((int) $node['amount_cents'], $display));
        }

        $clientId = (string) ($project->client_id ?? 'sin-cliente');
        $clientName = (string) ($project->client->name ?? 'Cliente');
        $clientNode = $this->node(
            'client:'.$clientId,
            $clientName,
            0,
            'client',
            $total,
            null,
            null,
            ['client_id' => $project->client_id],
        );
        $projectNode = $this->node(
            'project:'.$project->getKey(),
            (string) $project->name,
            1,
            'project',
            $total,
            null,
            null,
            [
                'project_id' => $project->getKey(),
                'code' => $project->code,
                'status' => $project->status,
            ],
        );

        $links = [
            [
                'source' => $clientNode['id'],
                'target' => $projectNode['id'],
                'value_cents' => $total->cents,
                'value' => $total->format(),
            ],
        ];

        foreach ($destinations as $node) {
            $links[] = [
                'source' => $projectNode['id'],
                'target' => $node['id'],
                'value_cents' => $node['amount_cents'],
                'value' => $node['amount'],
            ];
        }

        $totals = $this->totals($destinations, $total, $budgetTotal, $display);

        return [
            'project' => [
                'id' => $project->getKey(),
                'code' => $project->code,
                'name' => $project->name,
                'base_currency' => $base->value,
                'display_currency' => $display->value,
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
            'columns' => [
                ['key' => 'client', 'label' => 'Cliente'],
                ['key' => 'project', 'label' => 'Proyecto'],
                ['key' => 'destinations', 'label' => 'Destinos'],
            ],
            'can_see_rates' => $includeRates,
            'fx' => $currentFx->toArray(),
            'totals' => $totals,
            'nodes' => [$clientNode, $projectNode, ...$destinations],
            'links' => $links,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function peopleNodes(
        Project $project,
        Currency $base,
        Currency $display,
        ExchangeRateSnapshot $currentFx,
        bool $includeRates,
        bool $aggregatePeople,
    ): array {
        $nodes = [];
        $entries = $project->timeEntries->filter(
            static fn (TimeEntry $entry): bool => $entry->teamMember !== null,
        );

        if ($entries->isNotEmpty()) {
            /** @var array<string, array{member: TeamMember, minutes: int, cents: int}> $grouped */
            $grouped = [];

            foreach ($entries as $entry) {
                /** @var TimeEntry $entry */
                $member = $entry->teamMember;
                $id = (string) $member->getKey();
                $grouped[$id] ??= ['member' => $member, 'minutes' => 0, 'cents' => 0];
                $grouped[$id]['minutes'] += (int) $entry->minutes;
                $grouped[$id]['cents'] += (int) $entry->amount_cents;
            }

            foreach ($grouped as $group) {
                $amount = $currentFx->convert(Money::fromCents($group['cents'], $base), $display);
                $rate = null;

                if ($includeRates && $group['minutes'] > 0) {
                    $rateCents = intdiv($group['cents'] * 60 + intdiv($group['minutes'], 2), $group['minutes']);
                    $rate = $currentFx->convert(Money::fromCents($rateCents, $base), $display);
                }

                $nodes[] = $this->node(
                    'person:'.$group['member']->getKey(),
                    (string) $group['member']->name,
                    2,
                    'person',
                    $amount,
                    (int) $group['minutes'],
                    $rate,
                    [
                        'role' => $group['member']->role?->name,
                        'team_member_id' => $group['member']->getKey(),
                        'planned' => false,
                    ],
                );
            }
        } else {
            foreach ($project->budget_lines ?? [] as $line) {
                if (! is_array($line) || (int) ($line['amount_cents'] ?? 0) <= 0) {
                    continue;
                }

                $amount = $currentFx->convert(
                    Money::fromCents((int) $line['amount_cents'], $base),
                    $display,
                );
                $hours = (int) ($line['hours'] ?? 0);
                $rate = null;

                if ($includeRates && $hours > 0) {
                    $rateCurrency = Currency::fromCode((string) ($line['rate_currency'] ?? $base->value));
                    $rate = $currentFx->convert(
                        Money::fromCents((int) ($line['rate_cents'] ?? 0), $rateCurrency),
                        $display,
                    );
                }

                $nodes[] = $this->node(
                    'person:role:'.($line['role_id'] ?? $line['role_code'] ?? 'rol'),
                    (string) ($line['role_name'] ?? $line['role_code'] ?? 'Rol'),
                    2,
                    'person',
                    $amount,
                    $hours * 60,
                    $rate,
                    [
                        'role' => $line['role_name'] ?? $line['role_code'] ?? null,
                        'planned' => true,
                    ],
                );
            }
        }

        if ($aggregatePeople && count($nodes) > 1) {
            $amount = Money::zero($display);
            $minutes = 0;

            foreach ($nodes as $node) {
                $amount = $amount->add(Money::fromCents((int) $node['amount_cents'], $display));
                $minutes += (int) ($node['minutes'] ?? 0);
            }

            return [$this->node(
                'people:aggregate',
                'Equipo del proyecto',
                2,
                'people',
                $amount,
                $minutes,
                null,
                ['aggregated' => true, 'people_count' => count($nodes)],
            )];
        }

        return $nodes;
    }

    /**
     * Los gastos se agrupan por categoría y se convierten con el snapshot
     * congelado de cada movimiento (RN-11/RN-12).
     *
     * @return list<array<string, mixed>>
     */
    private function toolNodes(Project $project, Currency $base, Currency $display): array
    {
        $labels = [
            Expense::CATEGORY_HERRAMIENTAS => 'Herramientas',
            Expense::CATEGORY_INFRAESTRUCTURA => 'Infraestructura',
            Expense::CATEGORY_LICENCIAS => 'Licencias',
            Expense::CATEGORY_HONORARIOS => 'Honorarios',
            Expense::CATEGORY_OTROS => 'Otros gastos',
        ];

        $nodes = [];

        foreach ($labels as $category => $label) {
            $movements = $project->expenses->where('category', $category);

            if ($movements->isEmpty()) {
                continue;
            }

            $amount = Money::zero($display);

            foreach ($movements as $expense) {
                /** @var Expense $expense */
                $snapshot = ExchangeRateSnapshot::fromArray([
                    'rates' => $expense->fx_rates ?? [],
                    'date' => $expense->fx_date,
                    'source' => $expense->fx_source,
                    'fetched_at' => $expense->fx_fetched_at,
                ]);
                $baseCurrency = Currency::fromCode((string) ($expense->base_currency ?: $base->value));
                $amount = $amount->add($snapshot->convert(
                    Money::fromCents((int) $expense->base_amount_cents, $baseCurrency),
                    $display,
                ));
            }

            if ($amount->isPositive()) {
                $nodes[] = $this->node(
                    'tool:'.$category,
                    $label,
                    2,
                    'tool',
                    $amount,
                    null,
                    null,
                    ['category' => $category, 'count' => $movements->count()],
                );
            }
        }

        return $nodes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function taxNodes(
        Project $project,
        Currency $base,
        Currency $display,
        ExchangeRateSnapshot $currentFx,
    ): array {
        $nodes = [];

        foreach ($project->budget['extras'] ?? [] as $extra) {
            if (! is_array($extra)
                || ($extra['applies_to'] ?? '') !== 'base_mas_extras'
                || ! (bool) ($extra['active'] ?? false)
                || (int) ($extra['amount_cents'] ?? 0) <= 0) {
                continue;
            }

            $nodes[] = $this->node(
                'tax:'.($extra['code'] ?? 'impuesto'),
                (string) ($extra['name'] ?? 'Impuesto'),
                2,
                'tax',
                $currentFx->convert(Money::fromCents((int) $extra['amount_cents'], $base), $display),
                null,
                null,
                [
                    'percent' => (int) ($extra['percent'] ?? 0),
                    'code' => $extra['code'] ?? null,
                ],
            );
        }

        return $nodes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extraNodes(
        Project $project,
        Currency $base,
        Currency $display,
        ExchangeRateSnapshot $currentFx,
    ): array {
        $nodes = [];

        foreach ($project->budget['extras'] ?? [] as $extra) {
            if (! is_array($extra)
                || ($extra['applies_to'] ?? '') === 'base_mas_extras'
                || ! (bool) ($extra['active'] ?? false)
                || (int) ($extra['amount_cents'] ?? 0) <= 0) {
                continue;
            }

            $nodes[] = $this->node(
                'extra:'.($extra['code'] ?? 'extra'),
                (string) ($extra['name'] ?? 'Extra'),
                2,
                'extra',
                $currentFx->convert(Money::fromCents((int) $extra['amount_cents'], $base), $display),
                null,
                null,
                [
                    'percent' => (int) ($extra['percent'] ?? 0),
                    'type' => $extra['type'] ?? null,
                    'code' => $extra['code'] ?? null,
                ],
            );
        }

        return $nodes;
    }

    /**
     * Si ya hay horas reales, el presupuesto no ejercido se muestra como un
     * destino más para que el flujo cliente → proyecto cuadre con el total
     * planeado. Si el costo real supera la planeación, no se inventa reserva.
     *
     * @param  list<array<string, mixed>>  $destinations
     */
    private function reserveNode(array $destinations, Money $budgetTotal, Currency $display): ?array
    {
        $people = Money::zero($display);
        $tools = Money::zero($display);
        $taxes = Money::zero($display);
        $extras = Money::zero($display);

        foreach ($destinations as $node) {
            $amount = Money::fromCents((int) $node['amount_cents'], $display);
            match ($node['kind']) {
                'person', 'people' => $people = $people->add($amount),
                'tool' => $tools = $tools->add($amount),
                'tax' => $taxes = $taxes->add($amount),
                'extra' => $extras = $extras->add($amount),
                default => null,
            };
        }

        $reserve = $budgetTotal
            ->subtract($people)
            ->subtract($tools)
            ->subtract($taxes)
            ->subtract($extras);

        if (! $reserve->isPositive()) {
            return null;
        }

        return $this->node(
            'reserve:budget',
            'Reserva no ejercida',
            2,
            'reserve',
            $reserve,
            null,
            null,
            ['description' => 'Presupuesto planeado que aún no se consume en horas.'],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $destinations
     * @return array<string, mixed>
     */
    private function totals(
        array $destinations,
        Money $total,
        Money $budgetTotal,
        Currency $display,
    ): array {
        $byKind = [
            'people' => 0,
            'tools' => 0,
            'taxes' => 0,
            'extras' => 0,
            'reserve' => 0,
        ];
        $minutes = 0;

        foreach ($destinations as $node) {
            $cents = (int) $node['amount_cents'];
            $kind = (string) $node['kind'];

            if ($kind === 'person' || $kind === 'people') {
                $byKind['people'] += $cents;
                $minutes += (int) ($node['minutes'] ?? 0);
            } elseif ($kind === 'tool') {
                $byKind['tools'] += $cents;
            } elseif ($kind === 'tax') {
                $byKind['taxes'] += $cents;
            } elseif ($kind === 'extra') {
                $byKind['extras'] += $cents;
            } elseif ($kind === 'reserve') {
                $byKind['reserve'] += $cents;
            }
        }

        $result = [
            'total_cents' => $total->cents,
            'total' => $total->format(),
            'budget_total_cents' => $budgetTotal->cents,
            'budget_total' => $budgetTotal->format(),
            'people_cents' => $byKind['people'],
            'tools_cents' => $byKind['tools'],
            'taxes_cents' => $byKind['taxes'],
            'extras_cents' => $byKind['extras'],
            'reserve_cents' => $byKind['reserve'],
            'hours' => HourCost::formatHours($minutes),
            'currency' => $display->value,
            'destination_count' => count($destinations),
        ];

        foreach (['people', 'tools', 'taxes', 'extras', 'reserve'] as $key) {
            $result[$key] = Money::fromCents((int) $result[$key.'_cents'], $display)->format();
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function node(
        string $id,
        string $name,
        int $column,
        string $kind,
        Money $amount,
        ?int $minutes,
        ?Money $rate,
        array $meta = [],
    ): array {
        return [
            'id' => $id,
            'name' => $name,
            'column' => $column,
            'kind' => $kind,
            'amount_cents' => $amount->cents,
            'amount' => $amount->format(),
            'currency' => $amount->currency->value,
            'minutes' => $minutes,
            'hours' => $minutes !== null ? HourCost::formatHours($minutes) : null,
            'rate_cents' => $rate?->cents,
            'rate' => $rate?->format(),
            'meta' => $meta,
        ];
    }
}
