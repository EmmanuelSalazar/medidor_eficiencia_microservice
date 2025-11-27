<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdenesProduccion extends Model
{
    protected $table = 'ordenes_produccion';
    protected $fillable = [
        'id',
        'orden',
        'total_unidades'
    ];
}
