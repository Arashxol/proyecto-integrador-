<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Muestra extends Model {
    protected $table = 'muestras';
    protected $fillable = ['codigo_muestra', 'orden_id', 'tipo_analisis_id', 'tipo_muestra', 'estado', 'fecha_recoleccion', 'fecha_analisis', 'tecnico_asignado_id', 'observaciones'];

    protected $casts = [
        'fecha_recoleccion' => 'immutable_datetime',
        'fecha_recepcion' => 'immutable_datetime',
        'datos_priorizacion' => 'array',
    ];

    public static function registrar(OrdenAnalisis $orden, TipoAnalisis $examen, string $tipo): self
    {
        return $orden->getConnection()->transaction(function () use ($orden, $examen, $tipo) {
            // El identificador definitivo se asigna al obtener el ID de la muestra.
            $muestra = $orden->muestras()->create([
                'codigo_muestra' => 'TMP-'.Str::uuid(),
                'tipo_analisis_id' => $examen->id,
                'tipo_muestra' => $tipo,
                'estado' => 'Recolectado',
                'fecha_recoleccion' => now(),
            ]);

            $muestra->codigo_muestra = 'M-'.str_pad((string) $muestra->id, 4, '0', STR_PAD_LEFT);
            $muestra->saveQuietly();
            $muestra->resultado()->create([
                'resultado' => 'Pendiente de análisis',
                'valores_referencia' => $examen->valores_referencia,
                'estado' => 'Pendiente',
            ]);

            return $muestra;
        });
    }

    public function evaluacionPrioridad(): HasOne
    {
        return $this->hasOne(EvaluacionPrioridad::class)->latestOfMany();
    }

    public function evaluacionesPrioridad(): HasMany
    {
        return $this->hasMany(EvaluacionPrioridad::class);
    }

    public function orden(): BelongsTo {
        return $this->belongsTo(OrdenAnalisis::class, 'orden_id');
    }

    public function tipoAnalisis(): BelongsTo {
        return $this->belongsTo(TipoAnalisis::class, 'tipo_analisis_id');
    }

    public function resultado(): HasOne {
        return $this->hasOne(Resultado::class, 'muestra_id');
    }

    public function tecnico(): BelongsTo {
        return $this->belongsTo(\App\Models\User::class, 'tecnico_asignado_id');
    }
}
