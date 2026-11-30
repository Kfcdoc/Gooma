<?php

namespace App\Models\Concerns;

use LogicException;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Blindaje de RN-11: el importe, la divisa y el snapshot de cambio de un
 * movimiento no se pueden reescribir después de registrarlo. Las facturas
 * solo cambian de estado al cancelarse con motivo.
 */
trait GuardsFinancialSnapshot
{
    /** @var list<string> */
    private const IMMUTABLE_FIELDS = [
        'project_id',
        'concept',
        'amount_cents',
        'currency',
        'base_currency',
        'base_amount_cents',
        'movement_date',
        'fx_rates',
        'fx_source',
        'fx_date',
        'fx_fetched_at',
    ];

    public static function bootGuardsFinancialSnapshot(): void
    {
        static::updating(static function (Model $model): void {
            $changed = array_values(array_filter(
                self::IMMUTABLE_FIELDS,
                static fn (string $field): bool => $model->isDirty($field),
            ));

            if ($changed !== []) {
                throw new LogicException(
                    'Los movimientos financieros son inmutables: '.implode(', ', $changed),
                );
            }
        });
    }
}
