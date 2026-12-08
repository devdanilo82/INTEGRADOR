<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VentaDetalle extends Model
{
    public $timestamps = false;
    public $table = 'venta_detalles';
    public $primaryKey = 'detalle_id';

    protected $fillable = [
        'venta_id',
        'producto_id',
        'nombre_producto',
        'cantidad',
        'precio_unitario',
        'subtotal',
        'descuento',
        'iva_porcentaje',
        'impuesto',
        'costo_unitario',
    ];
}
