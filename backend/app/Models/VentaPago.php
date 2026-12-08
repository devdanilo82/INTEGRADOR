<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VentaPago extends Model
{
    public $timestamps = false;
    public $table = 'venta_pagos';
    public $primaryKey = 'pago_id';

    const EFECTIVO = 'EFECTIVO';
    const TARJETA = 'TARJETA';
    const TRANSFERENCIA = 'TRANSFERENCIA';
    const METODOS = [self::EFECTIVO, self::TARJETA, self::TRANSFERENCIA];

    protected $fillable = [
        'venta_id',
        'metodo',
        'monto',
        'referencia',
    ];

    protected $casts = [
        'monto' => 'float',
    ];
}
