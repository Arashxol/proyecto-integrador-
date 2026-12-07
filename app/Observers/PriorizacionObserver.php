<?php

namespace App\Observers;

use App\Models\Muestra;
use App\Models\OrdenAnalisis;
use App\Models\Resultado;
use App\Services\Priorizacion\ColaPriorizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

class PriorizacionObserver
{
    public function saved(Model $modelo): void
    {
        if ($modelo instanceof OrdenAnalisis && $modelo->wasRecentlyCreated) {
            return;
        }
        if ($modelo instanceof Resultado && !$modelo->wasChanged('muestra_id')) {
            $estadosFinales = ['Validado', 'Rechazado'];
            if (in_array($modelo->getRawOriginal('estado'), $estadosFinales, true) === in_array($modelo->estado, $estadosFinales, true)) {
                return;
            }
        }

        $campos = match (true) {
            $modelo instanceof Muestra => ['estado', 'fecha_recepcion', 'fecha_recoleccion', 'datos_priorizacion', 'tipo_analisis_id', 'tipo_muestra', 'orden_id'],
            $modelo instanceof OrdenAnalisis => ['estado', 'fecha_entrega_estimada'],
            $modelo instanceof Resultado => ['estado', 'muestra_id'],
        };

        if (!$modelo->wasRecentlyCreated && !$modelo->wasChanged($campos)) {
            return;
        }

        $muestraAnterior = $modelo instanceof Resultado && $modelo->wasChanged('muestra_id')
            ? $modelo->getRawOriginal('muestra_id')
            : null;

        DB::afterCommit(function () use ($modelo, $muestraAnterior) {
            $cola = app(ColaPriorizacion::class);
            $ahora = now()->toImmutable();
            if ($modelo instanceof OrdenAnalisis) {
                try {
                    $modelo->muestras()->select('id')->chunkById(100, function ($muestras) use ($cola, $ahora) {
                        foreach ($muestras as $muestra) {
                            $cola->intentar($muestra->id, $ahora);
                        }
                    });
                } catch (Throwable $error) {
                    report($error);
                }
                return;
            }

            $cola->intentar($modelo instanceof Muestra ? $modelo->id : $modelo->muestra_id, $ahora);
            if ($muestraAnterior) {
                $cola->intentar((int) $muestraAnterior, $ahora);
            }
        });
    }
}
