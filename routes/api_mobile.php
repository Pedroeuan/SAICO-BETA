<?php

use App\Http\Controllers\Mobile\Auth\MobileAuthController;
use App\Http\Controllers\Mobile\Vehiculos\MobileChecklistController;
use App\Http\Controllers\Mobile\Vehiculos\MobileCatalogController;
use App\Http\Controllers\Mobile\Vehiculos\MobileSalidaController;
use Illuminate\Support\Facades\Route;

Route::middleware(\App\Http\Middleware\EnsureAcademicDatabase::class)->group(function () {

// Separate read-only academic calculations. Native Sanctum without token timestamp writes.
Route::prefix('academico/combustible')->middleware(\App\Http\Middleware\AcademicFuelAccess::class)->group(function () {
    Route::get('/predicciones', [\App\Http\Controllers\Mobile\Vehiculos\AcademicFuelController::class, 'weekly']);
    Route::get('/modelo', [\App\Http\Controllers\Mobile\Vehiculos\AcademicFuelController::class, 'info']);
    Route::post('/predecir', [\App\Http\Controllers\Mobile\Vehiculos\AcademicFuelController::class, 'predict']);
    Route::post('/estimar', [\App\Http\Controllers\Mobile\Vehiculos\AcademicFuelController::class, 'estimate']);
    Route::post('/comparar', [\App\Http\Controllers\Mobile\Vehiculos\AcademicFuelController::class, 'compare']);
    Route::get('/rendimiento', [\App\Http\Controllers\Mobile\Vehiculos\AcademicFuelController::class, 'history']);
    Route::get('/evaluacion', [\App\Http\Controllers\Mobile\Vehiculos\AcademicFuelController::class, 'evaluation']);
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [MobileAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [MobileAuthController::class, 'logout']);
        Route::get('/me', [MobileAuthController::class, 'me']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    // Same authorization as the existing web fuel module; no new role grants.
    Route::middleware('can:vehiculos-admin-access')->group(function () {
        Route::get('/combustible/vehiculos', [\App\Http\Controllers\Mobile\Vehiculos\MobileFuelController::class, 'vehicles']);
        Route::get('/vehiculos/{vehiculo}/combustible', [\App\Http\Controllers\Mobile\Vehiculos\MobileFuelController::class, 'index']);
        Route::post('/vehiculos/{vehiculo}/combustible', [\App\Http\Controllers\Mobile\Vehiculos\MobileFuelController::class, 'store']);
    });
    Route::get('/analitica/vehiculos', [\App\Http\Controllers\Mobile\Vehiculos\MobileAnalyticsController::class, 'vehicles']);
    Route::get('/analitica/kpis', [\App\Http\Controllers\Mobile\Vehiculos\MobileAnalyticsController::class, 'index']);

    Route::prefix('catalogos')->group(function () {
        Route::get('/vehiculos-disponibles', [MobileCatalogController::class, 'availableVehicles']);
        Route::get('/usuarios-operativos', [MobileCatalogController::class, 'operationalUsers']);
    });

    Route::prefix('salidas')->group(function () {
        Route::get('/', [MobileSalidaController::class, 'index']);
        Route::get('/activa', [MobileSalidaController::class, 'active']);
        Route::get('/historial', [MobileSalidaController::class, 'history']);
        Route::post('/', [MobileSalidaController::class, 'store']);
        Route::get('/{salida}', [MobileSalidaController::class, 'show']);
        Route::post('/{salida}/checklist-salida', [MobileChecklistController::class, 'storeDeparture']);
        Route::post('/{salida}/checklist-entrada', [MobileChecklistController::class, 'storeArrival']);
    });
});
});
