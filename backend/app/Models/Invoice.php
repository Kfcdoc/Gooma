<?php

namespace App\Models;

use App\Models\Concerns\GuardsFinancialSnapshot;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Factura emitida al cliente (RN-07/RN-09).
 *
 * Solo existen dos estados: emitida y cancelada. Una factura emitida no se
 * edita: para corregirla se cancela con motivo y se genera una nueva.
 */
#[Fillable([
    'project_id',
    'folio',
    'sequence',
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
    'status',
    'cancellation_reason',
    'cancelled_at',
    'notes',
])]
class Invoice extends Model
{
    use GuardsFinancialSnapshot;

    public const STATUS_EMITIDA = 'emitida';

    public const STATUS_CANCELADA = 'cancelada';

    public const STATUSES = [self::STATUS_EMITIDA, self::STATUS_CANCELADA];

    protected $collection = 'invoices';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => self::STATUS_EMITIDA,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'amount_cents' => 'integer',
            'base_amount_cents' => 'integer',
            'cancelled_at' => 'datetime',
            'fx_rates' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isEmitida(): bool
    {
        return $this->status === self::STATUS_EMITIDA;
    }
}
