<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccesoUid extends Model
{
    protected $table = 'accesos_uid';
    protected $primaryKey = 'acceso_id';
    public $timestamps = false;

    protected $fillable = [
        'usuario_id',
        'uid',
        'autorizado',
        'created_at',
    ];

    protected $casts = [
        'autorizado' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id', 'usuario_id');
    }
}
