<?php

namespace App\Models;

use App\Models\Concerns\GuardsAuditLogImmutability;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Entrada de la bitácora de auditoría (RN-16/RN-17).
 *
 * Guarda quién hizo el cambio, qué acción ejecutó, los valores anterior y
 * nuevo, la fecha y hora, y los datos financieros del movimiento (importe,
 * divisa y snapshot de tipo de cambio) para que los reportes de RN-18 sean
 * autocontenidos.
 */
#[Fillable([
    'project_id',
    'user_id',
    'user_name',
    'user_email',
    'action',
    'auditable_type',
    'auditable_id',
    'auditable_label',
    'summary',
    'amount_cents',
    'currency',
    'base_amount_cents',
    'base_currency',
    'movement_date',
    'fx_rates',
    'fx_source',
    'fx_date',
    'fx_fetched_at',
    'before',
    'after',
])]
class AuditLog extends Model
{
    use GuardsAuditLogImmutability;

    public const TYPE_ADVANCE = 'advance';

    public const TYPE_INVOICE = 'invoice';

    public const TYPE_EXPENSE = 'expense';

    public const TYPE_PROJECT = 'project';

    public const ACTION_ADVANCE_CREATED = 'advance.created';

    public const ACTION_INVOICE_ISSUED = 'invoice.issued';

    public const ACTION_INVOICE_CANCELLED = 'invoice.cancelled';

    public const ACTION_EXPENSE_CREATED = 'expense.created';

    public const ACTION_EXTRAS_UPDATED = 'extras.updated';

    public const ACTIONS = [
        self::ACTION_ADVANCE_CREATED,
        self::ACTION_INVOICE_ISSUED,
        self::ACTION_INVOICE_CANCELLED,
        self::ACTION_EXPENSE_CREATED,
        self::ACTION_EXTRAS_UPDATED,
    ];

    /** @var array<string, string> */
    public const ACTION_LABELS = [
        self::ACTION_ADVANCE_CREATED => 'Anticipo registrado',
        self::ACTION_INVOICE_ISSUED => 'Factura emitida',
        self::ACTION_INVOICE_CANCELLED => 'Factura cancelada',
        self::ACTION_EXPENSE_CREATED => 'Gasto registrado',
        self::ACTION_EXTRAS_UPDATED => 'Extras actualizados',
    ];

    /** Los registros de bitácora solo tienen fecha de creación. */
    public const UPDATED_AT = null;

    protected $collection = 'audit_logs';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'base_amount_cents' => 'integer',
            'fx_rates' => 'array',
            'before' => 'array',
            'after' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function labelForAction(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? $action;
    }
}
