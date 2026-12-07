<?php

namespace App\Models\Concerns;

use LogicException;
use MongoDB\Laravel\Eloquent\Model;

/**
 * RN-17: la bitácora no se puede editar ni borrar desde el sistema.
 *
 * Además de no publicar endpoints de escritura, el modelo bloquea cualquier
 * actualización o borrado que se intente por código.
 */
trait GuardsAuditLogImmutability
{
    public static function bootGuardsAuditLogImmutability(): void
    {
        static::updating(static function (Model $model): void {
            throw new LogicException(
                'La bitácora de auditoría es inmutable: no se puede editar una entrada.',
            );
        });

        static::deleting(static function (Model $model): void {
            throw new LogicException(
                'La bitácora de auditoría es inmutable: no se puede borrar una entrada.',
            );
        });
    }
}
