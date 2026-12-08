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
        'categoria_id',
        'costo',
        'iva_porcentaje',
        'stock_minimo',
    ];

    public function categoria()
    {
        return $this->belongsTo(Categoria::class, 'categoria_id', 'categoria_id');
    }
}
