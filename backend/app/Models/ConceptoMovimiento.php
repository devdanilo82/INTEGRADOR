<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConceptoMovimiento extends Model
{
    public $timestamps = false;

    public $table = 'conceptos_movimiento';

    public $primaryKey = 'concepto_id';

    protected $fillable = [
        'nombre',
        'tipo',
        'es_traspaso',
        'activo',
    ];
}
