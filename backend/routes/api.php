<?php

use App\Http\Controllers\Api\V1\AdvanceController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuditReportController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutAllController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\ClientController;
use App\Http\Controllers\Api\V1\ClientPortalController;
use App\Http\Controllers\Api\V1\ExchangeRateController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\MoneyMapController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectExtrasController;
use App\Http\Controllers\Api\V1\ProjectFinanceController;
use App\Http\Controllers\Api\V1\ProjectShareLinkController;
use App\Http\Controllers\Api\V1\ProjectTechnologyController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\RoleRateController;
use App\Http\Controllers\Api\V1\SharedProjectController;
use App\Http\Controllers\Api\V1\TeamMemberController;
use App\Http\Controllers\Api\V1\TechnologyController;
use App\Http\Controllers\Api\V1\TimeEntryController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API de GooMaps (v1)
|--------------------------------------------------------------------------
| Autenticación por token Bearer de Sanctum. Las fases 3 y 4 cubren clientes,
| proyectos, equipo, horas, anticipos, facturas, gastos, extras y divisas.
| La fase 5 agrega la bitácora de solo lectura y los reportes de auditoría; la
| fase 6 el Mapa del Dinero y el portal público/autenticado del cliente.
*/

Route::prefix('v1')->group(function (): void {
    // Diagnóstico de infraestructura: aplicación + conexión a MongoDB.
    Route::get('/health', HealthController::class)->name('api.v1.health');

    // CU-01 Iniciar sesión (limitado para frenar fuerza bruta).
    Route::post('/auth/login', LoginController::class)
        ->middleware('throttle:6,1')
        ->name('api.v1.auth.login');

    // CU-15: enlace público de solo lectura; el token se valida por hash.
    Route::get('/shared/{token}', SharedProjectController::class)
        ->middleware('throttle:60,1')
        ->name('api.v1.shared.show');

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::post('/auth/logout', LogoutController::class)->name('api.v1.auth.logout');
        Route::post('/auth/logout-all', LogoutAllController::class)->name('api.v1.auth.logout-all');
        Route::get('/auth/me', MeController::class)->name('api.v1.auth.me');

        // Catálogos: lectura para todo usuario autenticado.
        Route::get('/roles', [RoleController::class, 'index']);
        Route::get('/roles/{role}', [RoleController::class, 'show']);
        Route::get('/roles/{role}/rates', [RoleRateController::class, 'index']);
        Route::get('/rates/vigente', [RoleRateController::class, 'current']);
        Route::get('/technologies', [TechnologyController::class, 'index']);
        Route::get('/technologies/{technology}', [TechnologyController::class, 'show']);

        // CU-11: tasas vigentes y conversiones (RN-10/RN-12).
        Route::get('/fx/current', [ExchangeRateController::class, 'current']);
        Route::get('/fx/convert', [ExchangeRateController::class, 'convert']);

        // Clientes y proyectos: lectura con alcance por rol (RN-20/RN-21).
        Route::get('/clients', [ClientController::class, 'index']);
        Route::get('/clients/{client}', [ClientController::class, 'show']);
        Route::get('/projects', [ProjectController::class, 'index']);
        Route::get('/projects/{project}', [ProjectController::class, 'show']);

        // Fase 6: Mapa del Dinero y portal autenticado de solo lectura.
        Route::get('/projects/{project}/money-map', [MoneyMapController::class, 'show']);
        Route::get('/projects/{project}/portal', [ClientPortalController::class, 'show']);

        // Fase 4: lectura de finanzas y extras con alcance RN-20/RN-21.
        Route::get('/projects/{project}/summary', [ProjectFinanceController::class, 'summary']);
        Route::get('/projects/{project}/extras', [ProjectExtrasController::class, 'index']);
        Route::get('/projects/{project}/advances', [AdvanceController::class, 'index']);
        Route::get('/projects/{project}/advances/{advance}', [AdvanceController::class, 'show']);
        Route::get('/projects/{project}/invoices', [InvoiceController::class, 'index']);
        Route::get('/projects/{project}/invoices/{invoice}', [InvoiceController::class, 'show']);
        Route::get('/projects/{project}/expenses', [ExpenseController::class, 'index']);
        Route::get('/projects/{project}/expenses/{expense}', [ExpenseController::class, 'show']);

        // CU-04 a CU-07: operaciones de gestor/administrador.
        Route::middleware('role:admin,gestor')->group(function (): void {
            Route::post('/clients', [ClientController::class, 'store']);
            Route::put('/clients/{client}', [ClientController::class, 'update']);
            Route::delete('/clients/{client}', [ClientController::class, 'destroy']);

            Route::post('/projects', [ProjectController::class, 'store']);
            Route::put('/projects/{project}', [ProjectController::class, 'update']);
            Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);

            Route::get('/projects/{project}/team', [TeamMemberController::class, 'index']);
            Route::post('/projects/{project}/team', [TeamMemberController::class, 'store']);
            Route::get('/projects/{project}/team/{teamMember}', [TeamMemberController::class, 'show']);
            Route::put('/projects/{project}/team/{teamMember}', [TeamMemberController::class, 'update']);
            Route::delete('/projects/{project}/team/{teamMember}', [TeamMemberController::class, 'destroy']);

            Route::get('/projects/{project}/hours', [TimeEntryController::class, 'index']);
            Route::post('/projects/{project}/hours', [TimeEntryController::class, 'store']);
            Route::get('/projects/{project}/hours/{timeEntry}', [TimeEntryController::class, 'show']);
            Route::put('/projects/{project}/hours/{timeEntry}', [TimeEntryController::class, 'update']);
            Route::delete('/projects/{project}/hours/{timeEntry}', [TimeEntryController::class, 'destroy']);

            Route::get('/projects/{project}/technologies', [ProjectTechnologyController::class, 'index']);
            Route::post('/projects/{project}/technologies', [ProjectTechnologyController::class, 'store']);
            Route::delete(
                '/projects/{project}/technologies/{technology}',
                [ProjectTechnologyController::class, 'destroy'],
            );

            // CU-08/CU-10: movimientos financieros y configuración de extras.
            Route::post('/projects/{project}/advances', [AdvanceController::class, 'store']);
            Route::post('/projects/{project}/invoices', [InvoiceController::class, 'store']);
            Route::post(
                '/projects/{project}/invoices/{invoice}/cancel',
                [InvoiceController::class, 'cancel'],
            );
            Route::post('/projects/{project}/expenses', [ExpenseController::class, 'store']);
            Route::put('/projects/{project}/extras', [ProjectExtrasController::class, 'update']);

            // Fase 5: bitácora de solo lectura y reportes PDF/Excel (RN-16 a RN-18).
            Route::get('/projects/{project}/audit', [AuditLogController::class, 'index']);
            Route::get('/projects/{project}/reports/audit', [AuditReportController::class, 'download']);

            // Fase 6: enlaces públicos revocables del portal (CU-15).
            Route::get('/projects/{project}/share-links', [ProjectShareLinkController::class, 'index']);
            Route::post('/projects/{project}/share-links', [ProjectShareLinkController::class, 'store']);
            Route::delete(
                '/projects/{project}/share-links/{shareLink}',
                [ProjectShareLinkController::class, 'destroy'],
            );
        });

        // CU-02/CU-03: administración de usuarios y catálogos.
        Route::middleware('role:admin')->group(function (): void {
            Route::apiResource('users', UserController::class);

            Route::post('/roles', [RoleController::class, 'store']);
            Route::put('/roles/{role}', [RoleController::class, 'update']);
            Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
            Route::post('/roles/{role}/rates', [RoleRateController::class, 'store']);

            Route::post('/technologies', [TechnologyController::class, 'store']);
            Route::put('/technologies/{technology}', [TechnologyController::class, 'update']);
            Route::delete('/technologies/{technology}', [TechnologyController::class, 'destroy']);
        });
    });
});
