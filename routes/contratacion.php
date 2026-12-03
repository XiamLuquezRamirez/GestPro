<?php

/*
 * Módulo de contratación.
 * Se incluye desde routes/api.php DENTRO del grupo auth:api, así que todas
 * estas rutas exigen JWT; aquí solo se agrega el permiso de escritura.
 */

use App\Http\Controllers\AnexoContratoController;
use App\Http\Controllers\ContratoController;
use App\Http\Controllers\InformeSupervisionController;
use App\Http\Controllers\ObligacionContratoController;
use App\Http\Controllers\PagoContratoController;
use App\Http\Controllers\ProcesoContratacionController;
use App\Http\Controllers\SecopController;
use App\Http\Controllers\TableroContratacionController;
use Illuminate\Support\Facades\Route;

// Lectura: cualquier usuario autenticado.
Route::get('/proyectos/{proyecto}/procesos', [ProcesoContratacionController::class, 'index'])
    ->name('procesos.index');
// Vista detallada del proceso (la página /contratacion/:procesoId). Sin GET /procesos/{id}: como
// con los contratos, se deja libre por si el SPA la usa.
Route::get('/procesos/{proceso}/detalle', [ProcesoContratacionController::class, 'detalle'])
    ->whereNumber('proceso')
    ->name('procesos.detalle');
Route::get('/procesos/{proceso}/precarga-contrato', [ProcesoContratacionController::class, 'precargaContrato'])
    ->name('procesos.precarga-contrato');
Route::get('/procesos/{proceso}/plantillas-compatibles', [ProcesoContratacionController::class, 'plantillasCompatibles'])
    ->name('procesos.plantillas-compatibles');

// Contratos de todos los proyectos (y los que no tienen proyecto). Sin GET /contratos ni
// GET /contratos/{id}: esas rutas son del SPA y no deben coincidir con la API.
Route::get('/contratos/buscar', [ContratoController::class, 'buscar'])
    ->name('contratos.buscar');
Route::get('/contratos/{contrato}/detalle', [ContratoController::class, 'detalle'])
    ->whereNumber('contrato')
    ->name('contratos.detalle');
// Informes de supervisión del contrato (fase 7C). Es ruta de API bajo /GestPro: el SPA no usa
// /contratos/{id}/informes.
Route::get('/contratos/{contrato}/informes', [InformeSupervisionController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.informes.index');
// Pagos reales del contrato y su resumen (fase 8A). Ruta de API bajo /GestPro.
Route::get('/contratos/{contrato}/pagos', [PagoContratoController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.pagos.index');
// Obligaciones del contrato y su resumen (fase 8B). Ruta de API bajo /GestPro.
Route::get('/contratos/{contrato}/obligaciones', [ObligacionContratoController::class, 'index'])
    ->whereNumber('contrato')
    ->name('contratos.obligaciones.index');

// Vista "Contratación" del tablero: todos los procesos, con filtros. El tablero del SPA es
// /dashboard?vista=contratacion: esta ruta no coincide con ninguna del SPA.
Route::get('/tablero/contratacion', [TableroContratacionController::class, 'index'])
    ->name('tablero.contratacion');

// Procesos de contratación y cierre de contratos: Administrador o Gestor.
Route::middleware('can:editar-datos')->group(function () {
    Route::post('/proyectos/{proyecto}/procesos', [ProcesoContratacionController::class, 'store'])
        ->name('procesos.store');
    Route::put('/procesos/{proceso}', [ProcesoContratacionController::class, 'update'])
        ->name('procesos.update');
    Route::post('/procesos/{proceso}/estado', [ProcesoContratacionController::class, 'cambiarEstado'])
        ->name('procesos.estado');
    Route::delete('/procesos/{proceso}', [ProcesoContratacionController::class, 'destroy'])
        ->name('procesos.destroy');
    Route::post('/procesos/{proceso}/expediente', [ProcesoContratacionController::class, 'crearExpediente'])
        ->name('procesos.expediente.store');

    // Cierre del contrato (fase 7A): cada acción cambia el estado y guarda sus datos de una vez.
    Route::post('/contratos/{contrato}/terminar', [ContratoController::class, 'terminar'])
        ->whereNumber('contrato')
        ->name('contratos.terminar');
    Route::post('/contratos/{contrato}/liquidar', [ContratoController::class, 'liquidar'])
        ->whereNumber('contrato')
        ->name('contratos.liquidar');

    // Suspensión y reinicio del contrato (fase 7B): cambian el estado y registran la suspensión.
    Route::post('/contratos/{contrato}/suspender', [ContratoController::class, 'suspender'])
        ->whereNumber('contrato')
        ->name('contratos.suspender');
    Route::post('/contratos/{contrato}/reiniciar', [ContratoController::class, 'reiniciar'])
        ->whereNumber('contrato')
        ->name('contratos.reiniciar');

    // Informes de supervisión (fase 7C): registrar, editar (POST: puede traer el archivo) y eliminar.
    Route::post('/contratos/{contrato}/informes', [InformeSupervisionController::class, 'store'])
        ->whereNumber('contrato')
        ->name('contratos.informes.store');
    Route::post('/informes-supervision/{informe}', [InformeSupervisionController::class, 'update'])
        ->whereNumber('informe')
        ->name('informes-supervision.update');
    Route::delete('/informes-supervision/{informe}', [InformeSupervisionController::class, 'destroy'])
        ->whereNumber('informe')
        ->name('informes-supervision.destroy');

    // Pagos (fase 8A): registrar, editar (POST: puede traer el archivo) y eliminar.
    Route::post('/contratos/{contrato}/pagos', [PagoContratoController::class, 'store'])
        ->whereNumber('contrato')
        ->name('contratos.pagos.store');
    Route::post('/pagos-contrato/{pago}', [PagoContratoController::class, 'update'])
        ->whereNumber('pago')
        ->name('pagos-contrato.update');
    Route::delete('/pagos-contrato/{pago}', [PagoContratoController::class, 'destroy'])
        ->whereNumber('pago')
        ->name('pagos-contrato.destroy');

    // Anexos de un contrato guardado: agregar (con el archivo) y eliminar, al momento.
    Route::post('/contratos/{contrato}/anexos', [AnexoContratoController::class, 'store'])
        ->whereNumber('contrato')
        ->name('contratos.anexos.store');
    Route::delete('/anexos-contrato/{anexo}', [AnexoContratoController::class, 'destroy'])
        ->whereNumber('anexo')
        ->name('anexos-contrato.destroy');

    // Obligaciones (fase 8B): registrar, editar (POST: puede traer el archivo) y eliminar.
    Route::post('/contratos/{contrato}/obligaciones', [ObligacionContratoController::class, 'store'])
        ->whereNumber('contrato')
        ->name('contratos.obligaciones.store');
    Route::post('/obligaciones-contrato/{obligacion}', [ObligacionContratoController::class, 'update'])
        ->whereNumber('obligacion')
        ->name('obligaciones-contrato.update');
    Route::delete('/obligaciones-contrato/{obligacion}', [ObligacionContratoController::class, 'destroy'])
        ->whereNumber('obligacion')
        ->name('obligaciones-contrato.destroy');
});

// SECOP II (datos abiertos): consultar para importar contratos. Administrador o Gestor, con
// límite de consultas: cada una llama a datos.gov.co.
Route::middleware(['can:editar-datos', 'throttle:30,1'])->prefix('secop')->group(function () {
    Route::get('/contratos', [SecopController::class, 'buscar'])
        ->name('secop.buscar');
    Route::get('/contratos-empresa', [SecopController::class, 'deEmpresa'])
        ->name('secop.empresa');
    Route::get('/contratos/{idContrato}', [SecopController::class, 'porId'])
        ->name('secop.contrato');
});
