<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Usuarios_Permisos extends Model
{
    public $timestamps = false;

    public $table = 'usuarios_permisos';

    protected $fillable = [
        'usuario_id',
        'permiso',
    ];
}
