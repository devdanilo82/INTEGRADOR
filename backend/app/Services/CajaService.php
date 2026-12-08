<?php

namespace App\Services;

use App\Models\MovimientoCaja;
use App\Models\TurnoCaja;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;

/*
 * Cálculos del turno de caja. El efectivo esperado en caja solo considera
 * dinero físico: fondo inicial + ventas en efectivo + entradas - salidas.
 * Las ventas con tarjeta o transferencia se reportan por separado.
 */
class CajaService
{
    public static function resumenTurno(TurnoCaja $turno): array
    {
        $ventas = Venta::where('turno_id', $turno->turno_id)
            ->selectRaw("
                SUM(CASE WHEN estado = 'COMPLETADA' THEN 1 ELSE 0 END) as cantidad_ventas,
                SUM(CASE WHEN estado = 'CANCELADA' THEN 1 ELSE 0 END) as cantidad_canceladas,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN total ELSE 0 END), 0) as ventas_totales,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN descuento ELSE 0 END), 0) as descuentos,
                COALESCE(SUM(CASE WHEN estado = 'COMPLETADA' THEN total - costo_total ELSE 0 END), 0) as utilidad
            ")
            ->first();

        $pagos = DB::table('venta_pagos')
            ->join('ventas', 'ventas.venta_id', '=', 'venta_pagos.venta_id')
            ->where('ventas.turno_id', $turno->turno_id)
            ->where('ventas.estado', Venta::COMPLETADA)
            ->groupBy('venta_pagos.metodo')
            ->selectRaw('venta_pagos.metodo, COALESCE(SUM(venta_pagos.monto), 0) as total')
            ->pluck('total', 'metodo');

        $caja = MovimientoCaja::where('turno_id', $turno->turno_id)
            ->groupBy('tipo')
            ->selectRaw('tipo, COALESCE(SUM(monto), 0) as total')
            ->pluck('total', 'tipo');

        $montoInicial = (float) $turno->monto_inicial;
        $efectivo = (float) ($pagos['EFECTIVO'] ?? 0);
        $entradas = (float) ($caja['ENTRADA'] ?? 0);
        $salidas = (float) ($caja['SALIDA'] ?? 0);

        return [
            'monto_inicial' => $montoInicial,
            'cantidad_ventas' => (int) ($ventas->cantidad_ventas ?? 0),
            'cantidad_canceladas' => (int) ($ventas->cantidad_canceladas ?? 0),
            'ventas_totales' => round((float) ($ventas->ventas_totales ?? 0), 2),
            'descuentos' => round((float) ($ventas->descuentos ?? 0), 2),
            'utilidad' => round((float) ($ventas->utilidad ?? 0), 2),
            'efectivo_ventas' => round($efectivo, 2),
            'tarjeta_ventas' => round((float) ($pagos['TARJETA'] ?? 0), 2),
            'transferencia_ventas' => round((float) ($pagos['TRANSFERENCIA'] ?? 0), 2),
            'entradas_efectivo' => round($entradas, 2),
            'salidas_efectivo' => round($salidas, 2),
            'monto_esperado' => round($montoInicial + $efectivo + $entradas - $salidas, 2),
        ];
    }
}
