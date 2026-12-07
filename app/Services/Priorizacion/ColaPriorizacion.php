<?php

namespace App\Services\Priorizacion;

use App\Models\EvaluacionPrioridad;
use App\Models\Muestra;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

class ColaPriorizacion
{
    public function __construct(private MotorPriorizacion $motor) {}

    public function configuracion(bool $bloquear = false): array
    {
        $query = DB::table('priorizacion_configuracion')->where('id', 1);
        $fila = ($bloquear ? $query->lockForUpdate() : $query)->first();

        return [
            'version' => (int) $fila->version,
            'parametros' => json_decode($fila->parametros, true, flags: JSON_THROW_ON_ERROR)
                + ['creado_en' => $fila->created_at],
        ];
    }

    public function candidatas(): Builder
    {
        return Muestra::query()
            ->where('muestras.estado', 'Recolectado')
            ->whereHas('orden', fn (Builder $orden) => $orden->whereIn('estado', ['Pendiente', 'En Proceso']))
            ->whereDoesntHave('resultado', fn (Builder $resultado) => $resultado->whereIn('estado', ['Validado', 'Rechazado']));
    }

    public function vigencia(Builder $consulta, array $config, CarbonImmutable $ahora): Builder
    {
        return $consulta->where('e.version_configuracion', $config['version'])
            ->where('e.verificado_en', '>', $ahora->subMinutes(config('priorizacion.intervalo_minutos')))
            ->whereColumn('e.verificado_en', '>=', 'muestras.updated_at')
            ->whereColumn('e.verificado_en', '>=', 'orden_prioridad.updated_at')
            ->where(fn (Builder $q) => $q->whereNull('e.manual_vence_en')->orWhere('e.manual_vence_en', '>', $ahora));
    }

    public function esVigente(Muestra $muestra, array $config, CarbonImmutable $ahora): bool
    {
        $actual = $muestra->evaluacionPrioridad;

        return $actual?->verificado_en
            && $actual->version_configuracion === $config['version']
            && $actual->verificado_en->gt($ahora->subMinutes(config('priorizacion.intervalo_minutos')))
            && $actual->verificado_en->gte($muestra->updated_at)
            && $actual->verificado_en->gte($muestra->orden->updated_at)
            && (!$actual->manual_vence_en || $actual->manual_vence_en->gt($ahora));
    }

    private function conEvaluacion(Builder $consulta): Builder
    {
        $ultimas = DB::table('priorizacion_evaluaciones')->selectRaw('muestra_id, MAX(id) AS id')->groupBy('muestra_id');

        return $consulta
            ->join('ordenes_analisis as orden_prioridad', 'orden_prioridad.id', '=', 'muestras.orden_id')
            ->leftJoinSub($ultimas, 'ultima', 'ultima.muestra_id', '=', 'muestras.id')
            ->leftJoin('priorizacion_evaluaciones as e', 'e.id', '=', 'ultima.id');
    }

    public function cola(array $config, CarbonImmutable $ahora): Builder
    {
        $desempate = ($config['parametros']['desempate'] ?? 'recepcion') === 'entrega'
            ? 'orden_prioridad.fecha_entrega_estimada, muestras.fecha_recepcion'
            : 'muestras.fecha_recepcion';

        $posiciones = $this->vigencia($this->conEvaluacion($this->candidatas()), $config, $ahora)
            ->where('e.estado', 'procesable')
            ->select('muestras.id')
            ->selectRaw("ROW_NUMBER() OVER (ORDER BY e.nivel, {$desempate}, muestras.id) AS posicion");

        return $this->conEvaluacion($this->candidatas())
            ->leftJoinSub($posiciones, 'pos', 'pos.id', '=', 'muestras.id')
            ->select(['muestras.*', 'pos.posicion'])
            ->with(['orden', 'tipoAnalisis', 'evaluacionPrioridad']);
    }

    public function porReevaluar(array $config, CarbonImmutable $ahora): Builder
    {
        return $this->conEvaluacion($this->candidatas())
            ->select('muestras.id')
            ->where(function (Builder $q) use ($config, $ahora) {
                $q->whereNull('e.verificado_en')
                    ->orWhere('e.version_configuracion', '!=', $config['version'])
                    ->orWhere('e.verificado_en', '<=', $ahora->subMinutes(config('priorizacion.intervalo_minutos')))
                    ->orWhereColumn('e.verificado_en', '<', 'muestras.updated_at')
                    ->orWhereColumn('e.verificado_en', '<', 'orden_prioridad.updated_at')
                    ->orWhere('e.manual_vence_en', '<=', $ahora);
            });
    }

    public function intentar(int $muestraId, CarbonImmutable $ahora): bool
    {
        try {
            $this->evaluar($muestraId, $ahora);
            return true;
        } catch (Throwable $error) {
            report($error);
            try {
                $ultima = EvaluacionPrioridad::where('muestra_id', $muestraId)->latest('id')->first();
                if ($ultima) {
                    EvaluacionPrioridad::whereKey($ultima->id)->where('verificado_en', '<=', $ahora)
                        ->update(['verificado_en' => null]);
                }
            } catch (Throwable $errorEstado) {
                report($errorEstado);
            }
            return false;
        }
    }

    public function evaluar(int $muestraId, CarbonImmutable $ahora): ?EvaluacionPrioridad
    {
        return DB::transaction(function () use ($muestraId, $ahora) {
            $muestra = Muestra::query()->lockForUpdate()->find($muestraId);
            if (!$muestra) {
                return null;
            }
            $muestra->load('orden');
            $anterior = $muestra->evaluacionPrioridad()->first();
            // Un evento atrasado no puede sustituir una observación más reciente.
            if ($anterior?->verificado_en?->gt($ahora)) {
                return $anterior;
            }

            $resultadoFinalizado = $muestra->resultado()->whereIn('estado', ['Validado', 'Rechazado'])->exists();
            $candidata = $muestra->estado === 'Recolectado'
                && in_array($muestra->orden->estado, ['Pendiente', 'En Proceso'], true)
                && !$resultadoFinalizado;
            if (!$candidata && !$anterior) {
                return null;
            }

            $entrega = $muestra->orden->fecha_entrega_estimada;
            $entrada = [
                'candidata' => $candidata,
                'estado_muestra' => $muestra->estado,
                'estado_orden' => $muestra->orden->estado,
                'resultado_finalizado' => $resultadoFinalizado,
                'recoleccion' => $muestra->fecha_recoleccion?->toDateTimeString(),
                'recepcion' => $muestra->fecha_recepcion?->toDateTimeString(),
                'entrega' => $entrega ? CarbonImmutable::parse($entrega, $ahora->getTimezone())->addDay()->startOfDay()->toDateTimeString() : null,
                'protocolo_clave' => $muestra->tipo_analisis_id.'|'.$muestra->tipo_muestra,
            ] + array_intersect_key($muestra->datos_priorizacion ?? [], array_flip([
                'identificacion', 'aptitud', 'urgencia', 'urgencia_autorizada_por',
                'urgencia_motivo', 'registrado_por', 'registrado_en',
            ]));

            $config = $this->configuracion();
            $traza = $this->motor->evaluar($entrada, $config['parametros'], $ahora);
            $cambio = DB::table('priorizacion_cambios')->where('muestra_id', $muestraId)->latest('id')->first();
            $manual = $cambio && $cambio->nueva && $cambio->vence_en
                && CarbonImmutable::parse($cambio->vence_en, $ahora->getTimezone())->gt($ahora);
            $efectiva = $traza['estado'] === 'procesable' ? ($manual ? $cambio->nueva : $traza['calculada']) : null;

            $huella = hash('sha256', json_encode([
                $entrada, $config['version'], $traza['estado'], $traza['calculada'], $efectiva,
                array_column($traza['activadas'], 'codigo'), $traza['versiones_reglas'], $traza['sin_datos'], $cambio?->id, (bool) $manual,
            ], JSON_THROW_ON_ERROR));
            if ($anterior?->huella === $huella) {
                $anterior->update(['verificado_en' => $ahora]);
                return $anterior;
            }

            $traza['entrada'] = $entrada;
            $traza['manual'] = $cambio ? [
                'id' => $cambio->id, 'vigente' => (bool) $manual, 'vence_en' => $cambio->vence_en,
            ] : null;

            return EvaluacionPrioridad::create([
                'muestra_id' => $muestraId,
                'version_configuracion' => $config['version'],
                'estado' => $traza['estado'],
                'calculada' => $traza['calculada'],
                'efectiva' => $efectiva,
                'nivel' => MotorPriorizacion::NIVELES[$efectiva] ?? null,
                'huella' => $huella,
                'evaluado_en' => $ahora,
                'verificado_en' => $ahora,
                'manual_vence_en' => $manual ? $cambio->vence_en : null,
                'traza' => $traza,
            ]);
        });
    }
}
