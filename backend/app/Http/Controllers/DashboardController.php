<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\TurnoCaja;
use App\Services\CajaService;

class DashboardController extends Controller
{
    public function get(Request $request)
    {
        try {
            $anio = (int) $request->query('anio', now()->year);

            // Las ventas canceladas no cuentan en los totales
            $resumenVentas = DB::table('ventas')
                ->where('estado', 'COMPLETADA')
                ->selectRaw('COUNT(*) as cantidad_ventas, COALESCE(SUM(total), 0) as total_vendido, COALESCE(SUM(total - costo_total), 0) as utilidad')
                ->first();

            $ventasHoy = DB::table('ventas')
                ->whereDate('fecha', today())
                ->selectRaw("
                    SUM(estado = 'COMPLETADA') as cantidad_ventas,
                    SUM(estado = 'CANCELADA') as canceladas,
                    COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN total END), 0) as total_vendido,
                    COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN total - costo_total END), 0) as utilidad
                ")
                ->first();

            $unidadesVendidas = (int) DB::table('venta_detalles')
                ->join('ventas', 'ventas.venta_id', '=', 'venta_detalles.venta_id')
                ->where('ventas.estado', 'COMPLETADA')
                ->sum('venta_detalles.cantidad');

            $stockBajoQuery = DB::table('productos as p')
                ->leftJoin('v_stock_almacen as s', 's.producto_id', '=', 'p.producto_id')
                ->where('p.activo', 1)
                ->where('p.stock_minimo', '>', 0)
                ->groupBy('p.producto_id', 'p.nombre', 'p.stock_minimo')
                ->havingRaw('COALESCE(SUM(s.stock_actual), 0) <= p.stock_minimo')
                ->selectRaw('p.producto_id, p.nombre, p.stock_minimo, COALESCE(SUM(s.stock_actual), 0) as stock');

            $stockBajo = (clone $stockBajoQuery)
                ->orderByRaw('COALESCE(SUM(s.stock_actual), 0) - p.stock_minimo')
                ->get()
                ->map(fn($r) => [
                    'producto_id' => (int) $r->producto_id,
                    'nombre' => $r->nombre,
                    'stock' => (int) $r->stock,
                    'stock_minimo' => (int) $r->stock_minimo,
                ]);

            $stockTotalAlmacenes = (int) DB::table('v_stock_almacen')->sum('stock_actual');

            $turnoAbierto = DB::table('turnos_caja')
                ->leftJoin('usuarios', 'turnos_caja.usuario_id', '=', 'usuarios.usuario_id')
                ->leftJoin('almacenes', 'turnos_caja.almacen_id', '=', 'almacenes.almacen_id')
                ->where('turnos_caja.estado', 'ABIERTO')
                ->orderByDesc('turnos_caja.turno_id')
                ->select(
                    'turnos_caja.turno_id',
                    'turnos_caja.usuario_id',
                    'turnos_caja.almacen_id',
                    'turnos_caja.monto_inicial',
                    'turnos_caja.fecha_apertura',
                    'usuarios.nombre_usuario',
                    'almacenes.nombre as almacen'
                )
                ->first();

            $turnoActivoData = null;
            if ($turnoAbierto) {
                $turnoActivoData = array_merge([
                    'turno_id' => (int) $turnoAbierto->turno_id,
                    'usuario_id' => (int) $turnoAbierto->usuario_id,
                    'nombre_usuario' => $turnoAbierto->nombre_usuario,
                    'almacen' => $turnoAbierto->almacen,
                    'fecha_apertura' => $turnoAbierto->fecha_apertura,
                ], CajaService::resumenTurno(TurnoCaja::find($turnoAbierto->turno_id)));
            }

            $resumenCortes = DB::table('turnos_caja')
                ->where('estado', 'CERRADO')
                ->selectRaw('COUNT(*) as total_cortes, COALESCE(SUM(ventas_totales), 0) as total_vendido_cortes, COALESCE(SUM(diferencia), 0) as diferencia_neta')
                ->first();

            $cortesRecientes = DB::table('turnos_caja')
                ->leftJoin('usuarios', 'turnos_caja.usuario_id', '=', 'usuarios.usuario_id')
                ->leftJoin('almacenes', 'turnos_caja.almacen_id', '=', 'almacenes.almacen_id')
                ->where('turnos_caja.estado', 'CERRADO')
                ->select(
                    'turnos_caja.turno_id',
                    'turnos_caja.fecha_cierre',
                    'turnos_caja.monto_inicial',
                    'turnos_caja.ventas_totales',
                    'turnos_caja.monto_esperado',
                    'turnos_caja.monto_contado',
                    'turnos_caja.diferencia',
                    'usuarios.nombre_usuario',
                    'almacenes.nombre as almacen'
                )
                ->orderByDesc('turnos_caja.fecha_cierre')
                ->orderByDesc('turnos_caja.turno_id')
                ->limit(10)
                ->get();

            $aniosDisponibles = DB::table('ventas')
                ->selectRaw('DISTINCT YEAR(fecha) as anio')
                ->orderByDesc('anio')
                ->pluck('anio')
                ->map(fn($y) => (int) $y)
                ->toArray();

            if (!in_array(now()->year, $aniosDisponibles)) {
                array_unshift($aniosDisponibles, now()->year);
            }

            $ventasPorMesRaw = DB::table('ventas')
                ->where('estado', 'COMPLETADA')
                ->whereYear('fecha', $anio)
                ->selectRaw('MONTH(fecha) as mes, COUNT(*) as cantidad, COALESCE(SUM(total), 0) as total')
                ->groupBy('mes')
                ->get()
                ->keyBy('mes');

            $meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
            $ventasPorMes = [];

            for ($m = 1; $m <= 12; $m++) {
                $registro = $ventasPorMesRaw->get($m);
                $ventasPorMes[] = [
                    'mes' => $meses[$m - 1],
                    'cantidad' => $registro ? (int) $registro->cantidad : 0,
                    'total' => $registro ? (float) $registro->total : 0,
                ];
            }

            $productosMasVendidos = DB::table('venta_detalles')
                ->join('ventas', 'ventas.venta_id', '=', 'venta_detalles.venta_id')
                ->where('ventas.estado', 'COMPLETADA')
                ->select(
                    'venta_detalles.producto_id',
                    'venta_detalles.nombre_producto',
                    DB::raw('SUM(venta_detalles.cantidad) as total_cantidad'),
                    DB::raw('SUM(venta_detalles.subtotal) as total_ingresos')
                )
                ->groupBy('venta_detalles.producto_id', 'venta_detalles.nombre_producto')
                ->orderByDesc('total_cantidad')
                ->limit(5)
                ->get();

            $ventasRecientes = DB::table('ventas')
                ->leftJoin('usuarios', 'ventas.usuario_id', '=', 'usuarios.usuario_id')
                ->select(
                    'ventas.venta_id',
                    'ventas.fecha',
                    'ventas.total',
                    'ventas.pago_con',
                    'ventas.cambio',
                    'ventas.estado',
                    'usuarios.nombre_usuario',
                    DB::raw('(SELECT COALESCE(SUM(cantidad), 0) FROM venta_detalles WHERE venta_detalles.venta_id = ventas.venta_id) as articulos')
                )
                ->orderByDesc('ventas.fecha')
                ->limit(10)
                ->get();

            $ingresosRecientes = DB::table('accesos_uid')
                ->leftJoin('usuarios', 'accesos_uid.usuario_id', '=', 'usuarios.usuario_id')
                ->select(
                    'accesos_uid.acceso_id',
                    'accesos_uid.uid',
                    'accesos_uid.autorizado',
                    'accesos_uid.created_at',
                    'usuarios.nombre_usuario'
                )
                ->orderByDesc('accesos_uid.created_at')
                ->limit(10)
                ->get();

            $data = [
                'resumen' => [
                    'total_vendido' => (float) $resumenVentas->total_vendido,
                    'cantidad_ventas' => (int) $resumenVentas->cantidad_ventas,
                    'ventas_hoy_total' => (float) $ventasHoy->total_vendido,
                    'ventas_hoy_cantidad' => (int) $ventasHoy->cantidad_ventas,
                    'ventas_hoy_canceladas' => (int) $ventasHoy->canceladas,
                    'utilidad_total' => (float) $resumenVentas->utilidad,
                    'utilidad_hoy' => (float) $ventasHoy->utilidad,
                    'productos_stock_bajo' => $stockBajo->count(),
                    'unidades_vendidas' => $unidadesVendidas,
                    'stock_total_almacenes' => $stockTotalAlmacenes,
                    'total_cortes' => (int) ($resumenCortes->total_cortes ?? 0),
                    'total_vendido_cortes' => (float) ($resumenCortes->total_vendido_cortes ?? 0),
                    'diferencia_neta_cortes' => (float) ($resumenCortes->diferencia_neta ?? 0),
                ],
                'turno_activo' => $turnoActivoData,
                'stock_bajo' => $stockBajo->take(10)->values(),
                'anio_actual' => $anio,
                'anios_disponibles' => $aniosDisponibles,
                'ventas_por_mes' => $ventasPorMes,
                'productos_mas_vendidos' => $productosMasVendidos,
                'ventas_recientes' => $ventasRecientes,
                'cortes_recientes' => $cortesRecientes,
                'ingresos_recientes' => $ingresosRecientes,
            ];

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
