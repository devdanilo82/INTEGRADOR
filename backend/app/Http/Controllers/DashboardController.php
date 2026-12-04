<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class DashboardController extends Controller
{
    public function get(Request $request)
    {
        try {
            $anio = (int) $request->query('anio', now()->year);

            $resumenVentas = DB::table('ventas')
                ->selectRaw('COUNT(*) as cantidad_ventas, COALESCE(SUM(total), 0) as total_vendido')
                ->first();

            $ventasHoy = DB::table('ventas')
                ->whereDate('fecha', today())
                ->selectRaw('COUNT(*) as cantidad_ventas, COALESCE(SUM(total), 0) as total_vendido')
                ->first();

            $unidadesVendidas = (int) DB::table('venta_detalles')->sum('cantidad');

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
                $statsTurno = DB::table('ventas')
                    ->where('turno_id', $turnoAbierto->turno_id)
                    ->selectRaw('COUNT(*) as cantidad_ventas, COALESCE(SUM(total), 0) as ventas_totales')
                    ->first();

                $montoInicial = (float) $turnoAbierto->monto_inicial;
                $ventasTurno = (float) ($statsTurno->ventas_totales ?? 0);

                $turnoActivoData = [
                    'turno_id' => (int) $turnoAbierto->turno_id,
                    'usuario_id' => (int) $turnoAbierto->usuario_id,
                    'nombre_usuario' => $turnoAbierto->nombre_usuario,
                    'almacen' => $turnoAbierto->almacen,
                    'monto_inicial' => $montoInicial,
                    'fecha_apertura' => $turnoAbierto->fecha_apertura,
                    'cantidad_ventas' => (int) ($statsTurno->cantidad_ventas ?? 0),
                    'ventas_totales' => $ventasTurno,
                    'monto_esperado' => $montoInicial + $ventasTurno,
                ];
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
                ->select(
                    'producto_id',
                    'nombre_producto',
                    DB::raw('SUM(cantidad) as total_cantidad'),
                    DB::raw('SUM(subtotal) as total_ingresos')
                )
                ->groupBy('producto_id', 'nombre_producto')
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
                    'unidades_vendidas' => $unidadesVendidas,
                    'stock_total_almacenes' => $stockTotalAlmacenes,
                    'total_cortes' => (int) ($resumenCortes->total_cortes ?? 0),
                    'total_vendido_cortes' => (float) ($resumenCortes->total_vendido_cortes ?? 0),
                    'diferencia_neta_cortes' => (float) ($resumenCortes->diferencia_neta ?? 0),
                ],
                'turno_activo' => $turnoActivoData,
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
