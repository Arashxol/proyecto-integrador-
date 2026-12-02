<?php

namespace Qa;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QaResultado extends Model
{
    protected $table = 'qa_resultados';
    protected $guarded = [];
    protected $casts = [
        'ejecucion_id' => 'int',
        'duracion_ms'  => 'int',
    ];

    public function ejecucion(): BelongsTo
    {
        return $this->belongsTo(QaEjecucion::class, 'ejecucion_id');
    }
}
