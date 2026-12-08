<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Categoria extends Model
{
    public $timestamps = false;
    public $table = 'categorias';
    public $primaryKey = 'categoria_id';

    protected $fillable = [
        'nombre',
        'color',
        'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];
}
