<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Almacen extends Model
{
    public $timestamps = false;

    public $table = 'almacenes';

    public $primaryKey = 'almacen_id';

    protected $fillable = [
        'nombre',
        'ubicacion',
        'activo',
    ];
}
