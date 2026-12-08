<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Producto extends Model
{
    public $timestamps = false;

    public $table = 'productos';

    public $primaryKey = 'producto_id';

    protected $fillable = [
        'codigo_barras',
        'nombre',
        'precio',
        'activo',
        'foto',
    ];
}
