<?php

namespace App\Models;

use App\Models\Concerns\GuardsFinancialSnapshot;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Gasto del proyecto (herramientas, infraestructura, licencias, etc.).
 *
 * Decisión del equipo: no genera IVA acreditable ni afecta el margen de
 * ganancia; por eso esos valores se guardan explícitamente en false.
 */
#[Fillable([
    'project_id',
    'concept',
    'category',
    'supplier',
    'amount_cents',
    'currency',
    'base_currency',
    'base_amount_cents',
    'movement_date',
    'fx_rates',
    'fx_source',
    'fx_date',
    'fx_fetched_at',
    'iva_creditable',
    'affects_margin',
    'notes',
])]
class Expense extends Model
{
    use GuardsFinancialSnapshot;

    public const CATEGORY_HERRAMIENTAS = 'herramientas';

    public const CATEGORY_INFRAESTRUCTURA = 'infraestructura';

    public const CATEGORY_LICENCIAS = 'licencias';

    public const CATEGORY_HONORARIOS = 'honorarios';

    public const CATEGORY_OTROS = 'otros';

    public const CATEGORIES = [
        self::CATEGORY_HERRAMIENTAS,
        self::CATEGORY_INFRAESTRUCTURA,
        self::CATEGORY_LICENCIAS,
        self::CATEGORY_HONORARIOS,
        self::CATEGORY_OTROS,
    ];

    protected $collection = 'expenses';

    /** @var array<string, mixed> */
    protected $attributes = [
        'iva_creditable' => false,
        'affects_margin' => false,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'base_amount_cents' => 'integer',
            'iva_creditable' => 'boolean',
            'affects_margin' => 'boolean',
            'fx_rates' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
