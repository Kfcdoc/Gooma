<?php

namespace App\Models;

use App\Models\Concerns\GuardsFinancialSnapshot;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Anticipo recibido del cliente (RN-06/RN-08).
 *
 * `fx_rates` congela todas las divisas soportadas al registrarlo. El anticipo
 * se aplica en la divisa base del proyecto al emitir la factura final.
 */
#[Fillable([
    'project_id',
    'concept',
    'reference',
    'amount_cents',
    'currency',
    'base_currency',
    'base_amount_cents',
    'applied_cents',
    'applied_at',
    'movement_date',
    'fx_rates',
    'fx_source',
    'fx_date',
    'fx_fetched_at',
    'notes',
])]
class Advance extends Model
{
    use GuardsFinancialSnapshot;

    protected $collection = 'advances';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'base_amount_cents' => 'integer',
            'applied_cents' => 'integer',
            'applied_at' => 'datetime',
            'fx_rates' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
