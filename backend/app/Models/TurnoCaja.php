<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TurnoCaja extends Model
{
    protected $table = 'turnos_caja';
    protected $primaryKey = 'turno_id';
    public $timestamps = false;

    protected $fillable = [
        'usuario_id',
        'almacen_id',
        'monto_inicial',
        'fecha_apertura',
        'fecha_cierre',
        'cantidad_ventas',
        'ventas_totales',
        'efectivo_ventas',
        'tarjeta_ventas',
        'transferencia_ventas',
        'entradas_efectivo',
        'salidas_efectivo',
        'cantidad_canceladas',
        'monto_esperado',
        'monto_contado',
        'diferencia',
        'observaciones_cierre',
        'estado'
    ];

    protected $casts = [
        'monto_inicial' => 'float',
        'cantidad_ventas' => 'integer',
        'ventas_totales' => 'float',
        'efectivo_ventas' => 'float',
        'tarjeta_ventas' => 'float',
        'transferencia_ventas' => 'float',
        'entradas_efectivo' => 'float',
        'salidas_efectivo' => 'float',
        'cantidad_canceladas' => 'integer',
        'monto_esperado' => 'float',
        'monto_contado' => 'float',
        'diferencia' => 'float'
    ];
}
