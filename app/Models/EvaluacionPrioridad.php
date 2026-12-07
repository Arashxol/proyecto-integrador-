<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluacionPrioridad extends Model
{
    protected $table = 'priorizacion_evaluaciones';

    public $timestamps = false;

    protected $fillable = [
        'muestra_id', 'version_configuracion', 'estado', 'calculada', 'efectiva',
        'nivel', 'huella', 'evaluado_en', 'verificado_en', 'manual_vence_en', 'traza',
    ];

    protected $casts = [
        'version_configuracion' => 'integer',
        'traza' => 'array',
        'evaluado_en' => 'immutable_datetime',
        'verificado_en' => 'immutable_datetime',
        'manual_vence_en' => 'immutable_datetime',
    ];
}
