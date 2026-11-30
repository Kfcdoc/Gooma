<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Movimientos financieros de la fase 4: anticipos, facturas y gastos.
 *
 * Cada documento guarda su propio snapshot de tipos de cambio (RN-11), por
 * eso no hay colección de tasas históricas que pueda modificarse después.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advances', function (Blueprint $table): void {
            $table->index('project_id');
            $table->index('movement_date');
            $table->index(['project_id', 'applied_cents']);
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->unique('folio');
            $table->index('project_id');
            $table->index('status');
            $table->index(['project_id', 'status']);
        });

        Schema::create('expenses', function (Blueprint $table): void {
            $table->index('project_id');
            $table->index('movement_date');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('advances');
    }
};
