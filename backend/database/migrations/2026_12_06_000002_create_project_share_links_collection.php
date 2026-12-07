<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enlaces públicos de solo lectura para el portal del cliente (CU-15).
 *
 * Se guarda únicamente el hash del token y un prefijo para identificarlo en
 * la interfaz. La revocación es lógica (`revoked_at`) para conservar el
 * historial de enlaces emitidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_share_links', function (Blueprint $table): void {
            $table->unique('token_hash');
            $table->index('project_id');
            $table->index(['project_id', 'revoked_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_share_links');
    }
};
