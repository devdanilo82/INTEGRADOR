<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Venta extends Model
{
    public $timestamps = false;
    public $table = 'ventas';
    public $primaryKey = 'venta_id';

    protected $fillable = [
        'usuario_id',
        'turno_id',
        'fecha',
        'total',
        'pago_con',
        'cambio',
    ];

    public function detalles()
    {
        return $this->hasMany(VentaDetalle::class, 'venta_id', 'venta_id');
    }
}
