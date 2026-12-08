<?php

use App\Http\Controllers\AlmacenController;
use App\Http\Controllers\CheckController;
use App\Http\Controllers\ConceptoMovimientoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PresenciaController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MovimientoController;
use App\Http\Controllers\TurnoCajaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\EstacionController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\ReporteController;
use App\Http\Middleware\Auth;
use Illuminate\Support\Facades\Route;

Route::post('login', [LoginController::class, 'login']);
Route::post('login_uid', [LoginController::class, 'login_uid']);
Route::post('presencia/actualizar', [PresenciaController::class, 'actualizar']);

Route::get('estaciones', [EstacionController::class, 'get']);
Route::get('usuario/get_UID', [UsuarioController::class, 'get_UID']);

Route::group(['middleware' => [Auth::class]], function () {
    Route::get('checkUser', function () {});
    Route::get('checkUsuarios', [CheckController::class, 'checkUsuarios']);
    Route::get('checkProductos', [CheckController::class, 'checkProductos']);
    Route::get('checkVentas', [CheckController::class, 'checkVentas']);
    Route::get('checkAlmacenes', [CheckController::class, 'checkAlmacenes']);
    Route::get('checkConceptos', [CheckController::class, 'checkConceptos']);
    Route::get('checkMovimientos', [CheckController::class, 'checkMovimientos']);
    Route::get('checkReportes', [CheckController::class, 'checkReportes']);
    Route::get('checkEstaciones', [CheckController::class, 'checkEstaciones']);

    Route::get('dashboard', [DashboardController::class, 'get']);

    Route::get('usuario/get', [UsuarioController::class, 'get']);
    Route::post('usuario/post_or_put', [UsuarioController::class, 'post_or_put']);
    Route::post('usuario/delete', [UsuarioController::class, 'delete']);

    Route::get('producto/get', [ProductoController::class, 'get']);
    Route::post('producto/post_or_put', [ProductoController::class, 'post_or_put']);
    Route::post('producto/delete', [ProductoController::class, 'delete']);

    Route::get('categoria/get', [CategoriaController::class, 'get']);
    Route::post('categoria/post_or_put', [CategoriaController::class, 'post_or_put']);
    Route::post('categoria/delete', [CategoriaController::class, 'delete']);

    Route::get('almacen/get', [AlmacenController::class, 'get']);
    Route::post('almacen/post_or_put', [AlmacenController::class, 'post_or_put']);
    Route::post('almacen/delete', [AlmacenController::class, 'delete']);

    Route::get('concepto/get', [ConceptoMovimientoController::class, 'get']);
    Route::post('concepto/post_or_put', [ConceptoMovimientoController::class, 'post_or_put']);
    Route::post('concepto/delete', [ConceptoMovimientoController::class, 'delete']);

    Route::get('movimiento/get', [MovimientoController::class, 'get']);
    Route::get('movimiento/stock', [MovimientoController::class, 'stock']);
    Route::get('movimiento/conceptos', [MovimientoController::class, 'conceptos']);
    Route::post('movimiento/registrar', [MovimientoController::class, 'registrar']);

    Route::get('turno_caja/actual', [TurnoCajaController::class, 'actual']);
    Route::post('turno_caja/abrir', [TurnoCajaController::class, 'abrir']);
    Route::post('turno_caja/cerrar', [TurnoCajaController::class, 'cerrar']);
    Route::get('turno_caja/historial', [TurnoCajaController::class, 'historial']);
    Route::get('turno_caja/movimientos', [TurnoCajaController::class, 'movimientos']);
    Route::post('turno_caja/movimiento', [TurnoCajaController::class, 'movimiento']);

    Route::get('ventas/get', [VentaController::class, 'get']);
    Route::post('ventas/post', [VentaController::class, 'post']);
    Route::post('ventas/cancelar', [VentaController::class, 'cancelar']);
    Route::get('ventas/ticket/{venta_id}', [VentaController::class, 'ticket'])->whereNumber('venta_id');

    Route::get('reportes/{tipo}', [ReporteController::class, 'get']);

    Route::get('estacion/listar', [EstacionController::class, 'listar']);
    Route::post('estacion/post_or_put', [EstacionController::class, 'post_or_put']);
    Route::post('estacion/delete', [EstacionController::class, 'delete']);
});
