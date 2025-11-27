<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReservaCapacidad extends Model
{
    protected $table = 'reserva_capacidad';
    protected $fillable = [
        'unidades_entregadas',
        'orden_produccion',
        'user_id',
        'referencia_destino_id',
    ];
}
