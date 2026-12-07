<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de auditoría de la fase 5 (RN-16/RN-17).
 *
 * Cada entrada conserva el usuario, la acción, el valor anterior y el nuevo,
 * además del importe y el snapshot de divisas del movimiento. La colección es
 * de solo anexar: la aplicación no expone endpoints de edición ni borrado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->index('project_id');
            $table->index('created_at');
            $table->index(['project_id', 'created_at']);
            $table->index(['project_id', 'action']);
            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
