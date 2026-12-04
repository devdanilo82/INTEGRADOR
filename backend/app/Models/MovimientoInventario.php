<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoInventario extends Model
{
    public $timestamps = false;

    public $table = 'movimientos_inventario';

    public $primaryKey = 'movimiento_id';

    protected $fillable = [
        'producto_id',
        'almacen_id',
        'concepto_id',
        'tipo',
        'cantidad',
        'usuario_id',
        'venta_id',
        'movimiento_relacionado_id',
        'observaciones',
        'fecha',
    ];
}
