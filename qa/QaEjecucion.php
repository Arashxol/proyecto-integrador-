<?php

namespace Qa;

use Illuminate\Database\Eloquent\Concerns\HasTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QaEjecucion extends Model
{
    use HasTimestamps;

    protected $table = 'qa_ejecuciones';
    protected $guarded = [];
    protected $casts = [
        'total'     => 'int',
        'pass'      => 'int',
        'fail'      => 'int',
        'skipped'   => 'int',
        'not_run'   => 'int',
        'duracion'  => 'int',
        'pct_exito' => 'float',
    ];

    public function resultados(): HasMany
    {
        return $this->hasMany(QaResultado::class, 'ejecucion_id');
    }

    public function resultadosPorEstado(string $estado): \Illuminate\Database\Eloquent\Collection
    {
        return $this->resultados()->where('estado', $estado)->get();
    }

    public function etiquetaSuite()
    {
        return $this->suite_label;
    }
}
