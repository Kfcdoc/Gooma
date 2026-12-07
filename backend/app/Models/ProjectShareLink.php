<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Enlace público de consulta para el portal del cliente (CU-15).
 *
 * El token en claro se entrega una sola vez al crearlo; en MongoDB solo vive
 * su hash SHA-256. Un enlace puede expirar o revocarse sin afectar la bitácora
 * ni los movimientos del proyecto.
 */
#[Fillable([
    'project_id',
    'created_by',
    'token_hash',
    'token_prefix',
    'label',
    'expires_at',
    'revoked_at',
])]
class ProjectShareLink extends Model
{
    protected $collection = 'project_share_links';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        /** @var Carbon|null $expiresAt */
        $expiresAt = $this->expires_at;

        return $expiresAt === null || $expiresAt->isFuture();
    }
}
