<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoCaja extends Model
{
    public $timestamps = false;
    public $table = 'movimientos_caja';
    public $primaryKey = 'movimiento_caja_id';

    protected $fillable = [
        'turno_id',
        'usuario_id',
        'tipo',
        'monto',
        'concepto',
        'fecha',
    ];

    protected $casts = [
        'monto' => 'float',
    ];
}
