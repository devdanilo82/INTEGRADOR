<?php

namespace App\Http\Controllers;

use Exception;
use App\Exports\ArrayExport;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use App\Http\Helpers\Utils;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

/*
 * Reportes del negocio. Cada reporte devuelve columnas, filas y totales en JSON para mostrarse
 * en pantalla; con ?formato=excel se descarga el mismo contenido como archivo .xlsx.
 *
 * Tipos de columna: texto, numero, moneda, porcentaje, fecha.
 */
class ReporteController extends Controller
{
    private const REPORTES = [
        'ventas_dia' => 'Ventas por día',
        'ventas_producto' => 'Ventas por producto',
        'cortes' => 'Cortes de caja',
        'kardex' => 'Kardex de inventario',
        'stock_bajo' => 'Productos bajo stock mínimo',
    ];

    public function get(Request $request, string $tipo)
    {
        if (!array_key_exists($tipo, self::REPORTES))
            return ApiResponse::errorResponse(e: 'Reporte no válido', class: $this, code: 400);

        $validator = Validator::make($request->query(), [
            'desde' => 'nullable|date',
            'hasta' => 'nullable|date|after_or_equal:desde',
            'producto_id' => ($tipo === 'kardex' ? 'required' : 'nullable') . '|integer|exists:productos,producto_id',
            'almacen_id' => 'nullable|integer|exists:almacenes,almacen_id',
            'formato' => 'nullable|in:json,excel',
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::REPORTES)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $desde = $request->query('desde') ?: now()->startOfMonth()->toDateString();
            $hasta = $request->query('hasta') ?: now()->toDateString();

            $reporte = match ($tipo) {
                'ventas_dia' => $this->ventasPorDia($desde, $hasta),
                'ventas_producto' => $this->ventasPorProducto($desde, $hasta),
                'cortes' => $this->cortes($desde, $hasta),
                'kardex' => $this->kardex((int) $request->query('producto_id'), $request->query('almacen_id'), $desde, $hasta),
                'stock_bajo' => $this->stockBajo(),
            };

            $reporte['titulo'] = self::REPORTES[$tipo];
            $reporte['desde'] = $desde;
            $reporte['hasta'] = $hasta;

            if ($request->query('formato') === 'excel') {
                return $this->descargarExcel($tipo, $reporte);
            }

            return ApiResponse::response(data: $reporte);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    private function ventasPorDia(string $desde, string $hasta): array
    {
        $ventas = DB::table('ventas')
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->groupBy(DB::raw('DATE(fecha)'))
            ->selectRaw("
                DATE(fecha) as fecha,
                SUM(estado = 'COMPLETADA') as ventas,
                SUM(estado = 'CANCELADA') as canceladas,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN subtotal END), 0) as subtotal,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN descuento END), 0) as descuento,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN total END), 0) as total,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN impuestos END), 0) as iva,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN costo_total END), 0) as costo
            ")
            ->orderBy('fecha')
            ->get()
            ->keyBy('fecha');

        $pagos = DB::table('venta_pagos')
            ->join('ventas', 'ventas.venta_id', '=', 'venta_pagos.venta_id')
            ->where('ventas.estado', 'COMPLETADA')
            ->whereDate('ventas.fecha', '>=', $desde)
            ->whereDate('ventas.fecha', '<=', $hasta)
            ->groupBy(DB::raw('DATE(ventas.fecha)'), 'venta_pagos.metodo')
            ->selectRaw('DATE(ventas.fecha) as fecha, venta_pagos.metodo, SUM(venta_pagos.monto) as monto')
            ->get();

        $pagosPorDia = [];
        foreach ($pagos as $p) {
            $pagosPorDia[$p->fecha][$p->metodo] = (float) $p->monto;
        }

        $filas = [];
        foreach ($ventas as $fecha => $v) {
            $total = (float) $v->total;
            $costo = (float) $v->costo;
            $filas[] = [
                'fecha' => $fecha,
                'ventas' => (int) $v->ventas,
                'canceladas' => (int) $v->canceladas,
                'subtotal' => (float) $v->subtotal,
                'descuento' => (float) $v->descuento,
                'total' => $total,
                'iva' => (float) $v->iva,
                'costo' => $costo,
                'utilidad' => round($total - $costo, 2),
                'efectivo' => $pagosPorDia[$fecha]['EFECTIVO'] ?? 0,
                'tarjeta' => $pagosPorDia[$fecha]['TARJETA'] ?? 0,
                'transferencia' => $pagosPorDia[$fecha]['TRANSFERENCIA'] ?? 0,
            ];
        }

        return [
            'columnas' => [
                ['field' => 'fecha', 'header' => 'Fecha', 'tipo' => 'fecha'],
                ['field' => 'ventas', 'header' => 'Ventas', 'tipo' => 'numero'],
                ['field' => 'canceladas', 'header' => 'Canceladas', 'tipo' => 'numero'],
                ['field' => 'subtotal', 'header' => 'Subtotal', 'tipo' => 'moneda'],
                ['field' => 'descuento', 'header' => 'Descuentos', 'tipo' => 'moneda'],
                ['field' => 'total', 'header' => 'Total', 'tipo' => 'moneda'],
                ['field' => 'iva', 'header' => 'IVA', 'tipo' => 'moneda'],
                ['field' => 'costo', 'header' => 'Costo', 'tipo' => 'moneda'],
                ['field' => 'utilidad', 'header' => 'Utilidad', 'tipo' => 'moneda'],
                ['field' => 'efectivo', 'header' => 'Efectivo', 'tipo' => 'moneda'],
                ['field' => 'tarjeta', 'header' => 'Tarjeta', 'tipo' => 'moneda'],
                ['field' => 'transferencia', 'header' => 'Transferencia', 'tipo' => 'moneda'],
            ],
            'filas' => $filas,
            'totales' => $this->sumar($filas, ['ventas', 'canceladas', 'subtotal', 'descuento', 'total', 'iva', 'costo', 'utilidad', 'efectivo', 'tarjeta', 'transferencia']),
        ];
    }

    private function ventasPorProducto(string $desde, string $hasta): array
    {
        $rows = DB::table('venta_detalles as d')
            ->join('ventas as v', 'v.venta_id', '=', 'd.venta_id')
            ->leftJoin('productos as p', 'p.producto_id', '=', 'd.producto_id')
            ->leftJoin('categorias as c', 'c.categoria_id', '=', 'p.categoria_id')
            ->where('v.estado', 'COMPLETADA')
            ->whereDate('v.fecha', '>=', $desde)
            ->whereDate('v.fecha', '<=', $hasta)
            ->groupBy('d.producto_id', 'p.codigo_barras', 'c.nombre')
            ->selectRaw('
                d.producto_id,
                MAX(d.nombre_producto) as producto,
                p.codigo_barras,
                c.nombre as categoria,
                SUM(d.cantidad) as cantidad,
                SUM(d.descuento) as descuento,
                SUM(d.subtotal) as total,
                SUM(d.costo_unitario * d.cantidad) as costo
            ')
            ->orderByDesc('total')
            ->get();

        $filas = $rows->map(function ($r) {
            $total = (float) $r->total;
            $costo = (float) $r->costo;
            $utilidad = round($total - $costo, 2);

            return [
                'producto' => $r->producto,
                'codigo_barras' => $r->codigo_barras ?? '',
                'categoria' => $r->categoria ?? 'Sin categoría',
                'cantidad' => (int) $r->cantidad,
                'descuento' => (float) $r->descuento,
                'total' => $total,
                'costo' => $costo,
                'utilidad' => $utilidad,
                'margen' => $total > 0 ? round($utilidad / $total * 100, 2) : 0,
            ];
        })->all();

        $totales = $this->sumar($filas, ['cantidad', 'descuento', 'total', 'costo', 'utilidad']);
        $totales['margen'] = $totales['total'] > 0 ? round($totales['utilidad'] / $totales['total'] * 100, 2) : 0;

        return [
            'columnas' => [
                ['field' => 'producto', 'header' => 'Producto', 'tipo' => 'texto'],
                ['field' => 'codigo_barras', 'header' => 'Código', 'tipo' => 'texto'],
                ['field' => 'categoria', 'header' => 'Categoría', 'tipo' => 'texto'],
                ['field' => 'cantidad', 'header' => 'Unidades', 'tipo' => 'numero'],
                ['field' => 'descuento', 'header' => 'Descuentos', 'tipo' => 'moneda'],
                ['field' => 'total', 'header' => 'Vendido', 'tipo' => 'moneda'],
                ['field' => 'costo', 'header' => 'Costo', 'tipo' => 'moneda'],
                ['field' => 'utilidad', 'header' => 'Utilidad', 'tipo' => 'moneda'],
                ['field' => 'margen', 'header' => 'Margen', 'tipo' => 'porcentaje'],
            ],
            'filas' => $filas,
            'totales' => $totales,
        ];
    }

    private function cortes(string $desde, string $hasta): array
    {
        $rows = DB::table('turnos_caja as t')
            ->leftJoin('usuarios as u', 'u.usuario_id', '=', 't.usuario_id')
            ->where('t.estado', 'CERRADO')
            ->whereDate('t.fecha_cierre', '>=', $desde)
            ->whereDate('t.fecha_cierre', '<=', $hasta)
            ->orderBy('t.fecha_cierre')
            ->get(['t.*', 'u.nombre_usuario as cajero']);

        $filas = $rows->map(fn($t) => [
            'turno_id' => (int) $t->turno_id,
            'cajero' => $t->cajero ?? '',
            'fecha_apertura' => $t->fecha_apertura,
            'fecha_cierre' => $t->fecha_cierre,
            'cantidad_ventas' => (int) $t->cantidad_ventas,
            'cantidad_canceladas' => (int) ($t->cantidad_canceladas ?? 0),
            'monto_inicial' => (float) $t->monto_inicial,
            'ventas_totales' => (float) $t->ventas_totales,
            'efectivo_ventas' => (float) ($t->efectivo_ventas ?? 0),
            'tarjeta_ventas' => (float) ($t->tarjeta_ventas ?? 0),
            'transferencia_ventas' => (float) ($t->transferencia_ventas ?? 0),
            'entradas_efectivo' => (float) ($t->entradas_efectivo ?? 0),
            'salidas_efectivo' => (float) ($t->salidas_efectivo ?? 0),
            'monto_esperado' => (float) $t->monto_esperado,
            'monto_contado' => (float) $t->monto_contado,
            'diferencia' => (float) $t->diferencia,
        ])->all();

        return [
            'columnas' => [
                ['field' => 'turno_id', 'header' => 'Turno', 'tipo' => 'numero'],
                ['field' => 'cajero', 'header' => 'Cajero', 'tipo' => 'texto'],
                ['field' => 'fecha_apertura', 'header' => 'Apertura', 'tipo' => 'fecha'],
                ['field' => 'fecha_cierre', 'header' => 'Cierre', 'tipo' => 'fecha'],
                ['field' => 'cantidad_ventas', 'header' => 'Ventas', 'tipo' => 'numero'],
                ['field' => 'cantidad_canceladas', 'header' => 'Canceladas', 'tipo' => 'numero'],
                ['field' => 'monto_inicial', 'header' => 'Fondo', 'tipo' => 'moneda'],
                ['field' => 'ventas_totales', 'header' => 'Vendido', 'tipo' => 'moneda'],
                ['field' => 'efectivo_ventas', 'header' => 'Efectivo', 'tipo' => 'moneda'],
                ['field' => 'tarjeta_ventas', 'header' => 'Tarjeta', 'tipo' => 'moneda'],
                ['field' => 'transferencia_ventas', 'header' => 'Transferencia', 'tipo' => 'moneda'],
                ['field' => 'entradas_efectivo', 'header' => 'Entradas', 'tipo' => 'moneda'],
                ['field' => 'salidas_efectivo', 'header' => 'Salidas', 'tipo' => 'moneda'],
                ['field' => 'monto_esperado', 'header' => 'Esperado', 'tipo' => 'moneda'],
                ['field' => 'monto_contado', 'header' => 'Contado', 'tipo' => 'moneda'],
                ['field' => 'diferencia', 'header' => 'Diferencia', 'tipo' => 'moneda'],
            ],
            'filas' => $filas,
            'totales' => $this->sumar($filas, [
                'cantidad_ventas', 'cantidad_canceladas', 'ventas_totales', 'efectivo_ventas', 'tarjeta_ventas',
                'transferencia_ventas', 'entradas_efectivo', 'salidas_efectivo', 'diferencia',
            ]),
        ];
    }

    /*
     * Kardex: todos los movimientos de un producto con su saldo acumulado.
     * El saldo inicial suma los movimientos anteriores a la fecha "desde".
     */
    private function kardex(int $productoId, $almacenId, string $desde, string $hasta): array
    {
        $base = DB::table('movimientos_inventario as m')
            ->where('m.producto_id', $productoId)
            ->when($almacenId, fn($q) => $q->where('m.almacen_id', $almacenId));

        $saldoInicial = (int) (clone $base)
            ->whereDate('m.fecha', '<', $desde)
            ->selectRaw("COALESCE(SUM(CASE WHEN m.tipo = 'ENTRADA' THEN m.cantidad ELSE -CAST(m.cantidad AS SIGNED) END), 0) as saldo")
            ->value('saldo');

        $movs = (clone $base)
            ->join('almacenes as a', 'a.almacen_id', '=', 'm.almacen_id')
            ->join('conceptos_movimiento as c', 'c.concepto_id', '=', 'm.concepto_id')
            ->leftJoin('usuarios as u', 'u.usuario_id', '=', 'm.usuario_id')
            ->whereDate('m.fecha', '>=', $desde)
            ->whereDate('m.fecha', '<=', $hasta)
            ->orderBy('m.fecha')
            ->orderBy('m.movimiento_id')
            ->get(['m.*', 'a.nombre as almacen', 'c.nombre as concepto', 'u.nombre_usuario as usuario']);

        $saldo = $saldoInicial;
        $filas = [];
        foreach ($movs as $m) {
            $entrada = $m->tipo === 'ENTRADA' ? (int) $m->cantidad : 0;
            $salida = $m->tipo === 'SALIDA' ? (int) $m->cantidad : 0;
            $saldo += $entrada - $salida;

            $filas[] = [
                'fecha' => $m->fecha,
                'almacen' => $m->almacen,
                'concepto' => $m->concepto,
                'entrada' => $entrada,
                'salida' => $salida,
                'saldo' => $saldo,
                'venta_id' => $m->venta_id ? '#' . $m->venta_id : '',
                'usuario' => $m->usuario ?? '',
                'observaciones' => $m->observaciones ?? '',
            ];
        }

        $producto = DB::table('productos')->where('producto_id', $productoId)->value('nombre');
        $totales = $this->sumar($filas, ['entrada', 'salida']);
        $totales['saldo'] = $saldo;

        return [
            'producto' => $producto,
            'saldo_inicial' => $saldoInicial,
            'columnas' => [
                ['field' => 'fecha', 'header' => 'Fecha', 'tipo' => 'fecha'],
                ['field' => 'almacen', 'header' => 'Almacén', 'tipo' => 'texto'],
                ['field' => 'concepto', 'header' => 'Concepto', 'tipo' => 'texto'],
                ['field' => 'entrada', 'header' => 'Entrada', 'tipo' => 'numero'],
                ['field' => 'salida', 'header' => 'Salida', 'tipo' => 'numero'],
                ['field' => 'saldo', 'header' => 'Saldo', 'tipo' => 'numero'],
                ['field' => 'venta_id', 'header' => 'Venta', 'tipo' => 'texto'],
                ['field' => 'usuario', 'header' => 'Usuario', 'tipo' => 'texto'],
                ['field' => 'observaciones', 'header' => 'Observaciones', 'tipo' => 'texto'],
            ],
            'filas' => $filas,
            'totales' => $totales,
        ];
    }

    private function stockBajo(): array
    {
        $rows = DB::table('productos as p')
            ->leftJoin('v_stock_almacen as s', 's.producto_id', '=', 'p.producto_id')
            ->leftJoin('categorias as c', 'c.categoria_id', '=', 'p.categoria_id')
            ->where('p.activo', 1)
            ->where('p.stock_minimo', '>', 0)
            ->groupBy('p.producto_id', 'p.nombre', 'p.codigo_barras', 'p.stock_minimo', 'p.costo', 'c.nombre')
            ->havingRaw('COALESCE(SUM(s.stock_actual), 0) <= p.stock_minimo')
            ->selectRaw('p.producto_id, p.nombre, p.codigo_barras, c.nombre as categoria, p.stock_minimo, p.costo, COALESCE(SUM(s.stock_actual), 0) as stock')
            ->orderByRaw('COALESCE(SUM(s.stock_actual), 0) - p.stock_minimo')
            ->get();

        $filas = $rows->map(function ($r) {
            $faltante = max(0, (int) $r->stock_minimo - (int) $r->stock);

            return [
                'producto' => $r->nombre,
                'codigo_barras' => $r->codigo_barras ?? '',
                'categoria' => $r->categoria ?? 'Sin categoría',
                'stock' => (int) $r->stock,
                'stock_minimo' => (int) $r->stock_minimo,
                'faltante' => $faltante,
                'costo_reposicion' => round($faltante * (float) $r->costo, 2),
            ];
        })->all();

        return [
            'columnas' => [
                ['field' => 'producto', 'header' => 'Producto', 'tipo' => 'texto'],
                ['field' => 'codigo_barras', 'header' => 'Código', 'tipo' => 'texto'],
                ['field' => 'categoria', 'header' => 'Categoría', 'tipo' => 'texto'],
                ['field' => 'stock', 'header' => 'Stock actual', 'tipo' => 'numero'],
                ['field' => 'stock_minimo', 'header' => 'Stock mínimo', 'tipo' => 'numero'],
                ['field' => 'faltante', 'header' => 'Para llegar al mínimo', 'tipo' => 'numero'],
                ['field' => 'costo_reposicion', 'header' => 'Costo de reposición', 'tipo' => 'moneda'],
            ],
            'filas' => $filas,
            'totales' => $this->sumar($filas, ['faltante', 'costo_reposicion']),
        ];
    }

    private function sumar(array $filas, array $campos): array
    {
        $totales = [];
        foreach ($campos as $c) {
            $totales[$c] = round(array_sum(array_column($filas, $c)), 2);
        }
        return $totales;
    }

    private function descargarExcel(string $tipo, array $reporte)
    {
        $campos = array_column($reporte['columnas'], 'field');
        $encabezados = array_column($reporte['columnas'], 'header');

        $filas = array_map(fn($f) => array_map(fn($c) => $f[$c] ?? '', $campos), $reporte['filas']);

        if (!empty($reporte['totales'])) {
            $filaTotal = array_map(fn($c) => $reporte['totales'][$c] ?? '', $campos);
            $filaTotal[0] = 'TOTAL';
            $filas[] = $filaTotal;
        }

        $nombre = "{$tipo}_{$reporte['desde']}_{$reporte['hasta']}.xlsx";

        return Excel::download(new ArrayExport($encabezados, $filas, $reporte['titulo']), $nombre);
    }
}
