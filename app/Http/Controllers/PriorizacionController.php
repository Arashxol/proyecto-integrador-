<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaLog;
use App\Models\Muestra;
use App\Services\Priorizacion\ColaPriorizacion;
use App\Services\Priorizacion\MotorPriorizacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PriorizacionController extends Controller
{
    public function index(Request $request, ColaPriorizacion $cola)
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:120'],
            'vista' => ['nullable', 'in:procesamiento,revision'],
            'prioridad' => ['nullable', Rule::in(array_keys(MotorPriorizacion::NIVELES))],
            'tipo' => ['nullable', Rule::in(MotorPriorizacion::TIPOS)],
            'urgencia' => ['nullable', 'in:ordinaria,autorizada'],
        ]);
        $ahora = now()->toImmutable();
        $config = $cola->configuracion();
        $revision = ($filtros['vista'] ?? null) === 'revision';
        $query = $cola->cola($config, $ahora);
        $revision ? $query->whereNull('pos.posicion') : $query->whereNotNull('pos.posicion');

        if ($buscar = $filtros['buscar'] ?? null) {
            $query->where(function (Builder $q) use ($buscar) {
                $q->where('muestras.codigo_muestra', 'like', "%{$buscar}%")
                    ->orWhereHas('orden', fn (Builder $orden) => $orden->where('codigo_orden', 'like', "%{$buscar}%"))
                    ->orWhereHas('tipoAnalisis', fn (Builder $examen) => $examen->where('nombre', 'like', "%{$buscar}%"));
            });
        }

        $query->when($filtros['tipo'] ?? null, fn (Builder $q, $tipo) => $q->where('muestras.tipo_muestra', $tipo))
            ->when($filtros['urgencia'] ?? null, fn (Builder $q, $urgencia) => $q->where('muestras.datos_priorizacion->urgencia', $urgencia));
        if (!$revision && !empty($filtros['prioridad'])) {
            $query->where('e.efectiva', $filtros['prioridad']);
        }

        $muestras = ($revision ? $query->orderBy('muestras.id') : $query->orderBy('pos.posicion'))
            ->paginate(20)->withQueryString();

        return view('priorizacion.index', compact('muestras', 'revision', 'ahora', 'config', 'cola'));
    }

    public function show(Muestra $muestra, ColaPriorizacion $cola)
    {
        $muestra->load(['orden', 'tipoAnalisis', 'evaluacionPrioridad']);
        $config = $cola->configuracion();
        $ahora = now()->toImmutable();
        $candidata = $cola->candidatas()->whereKey($muestra->id)->exists();
        $actual = $muestra->evaluacionPrioridad;
        $desactualizada = !$cola->esVigente($muestra, $config, $ahora);

        $historial = $muestra->evaluacionesPrioridad()->latest('id')->paginate(10, pageName: 'evaluaciones')->withQueryString();
        $cambios = DB::table('priorizacion_cambios as c')->leftJoin('users as u', 'u.id', '=', 'c.usuario_id')
            ->where('c.muestra_id', $muestra->id)
            ->select('c.*', 'u.name as usuario')->orderByDesc('c.id')->paginate(10, pageName: 'cambios')->withQueryString();

        return view('priorizacion.show', compact('muestra', 'actual', 'desactualizada', 'historial', 'cambios', 'candidata'));
    }

    public function capturarResultado(Muestra $muestra, ColaPriorizacion $cola)
    {
        $muestra->load(['orden.paciente', 'tipoAnalisis', 'resultado', 'evaluacionPrioridad']);
        if ($muestra->evaluacionPrioridad?->estado !== 'procesable'
            || !$cola->candidatas()->whereKey($muestra->id)->exists()
            || !$cola->esVigente($muestra, $cola->configuracion(), now()->toImmutable())) {
            return redirect()->route('priorizacion.index')
                ->withErrors(['muestra' => 'La muestra ya no está disponible en la cola de procesamiento.']);
        }

        return view('priorizacion.resultado', compact('muestra'));
    }

    public function registrar(Request $request, Muestra $muestra, ColaPriorizacion $cola)
    {
        $datos = $request->validate([
            'fecha_recepcion' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s'],
            'identificacion' => ['nullable', 'in:confirmada,inconsistente'],
            'aptitud' => ['nullable', 'in:apta,no_apta'],
            'urgencia' => ['nullable', 'in:ordinaria,autorizada'],
            'urgencia_motivo' => ['nullable', 'required_if:urgencia,autorizada', 'string', 'max:500'],
        ], [
            'fecha_recepcion.date_format' => 'Ingresa una fecha y hora de recepción válidas.',
            'urgencia_motivo.required_if' => 'Escribe el motivo para registrar la urgencia como autorizada.',
            'urgencia_motivo.max' => 'El motivo puede tener hasta 500 caracteres.',
        ]);

        DB::transaction(function () use ($muestra, $datos, $request, $cola) {
            $actual = Muestra::lockForUpdate()->findOrFail($muestra->id);
            abort_unless($cola->candidatas()->whereKey($actual->id)->exists(), 409);
            $recepcion = isset($datos['fecha_recepcion'])
                ? CarbonImmutable::parse($datos['fecha_recepcion'], config('priorizacion.zona_horaria'))
                    ->setTimezone(config('app.timezone'))
                : null;
            if ($recepcion?->isFuture()) {
                throw ValidationException::withMessages(['fecha_recepcion' => 'La recepción no puede estar en el futuro.']);
            }
            if ($recepcion && $actual->fecha_recoleccion && $recepcion->lt($actual->fecha_recoleccion)) {
                throw ValidationException::withMessages(['fecha_recepcion' => 'La recepción debe ser igual o posterior a la recolección indicada en el formulario.']);
            }

            $anterior = $actual->datos_priorizacion ?? [];
            $entrada = [
                'identificacion' => $datos['identificacion'] ?? null,
                'aptitud' => $datos['aptitud'] ?? null,
                'urgencia' => $datos['urgencia'] ?? null,
                'urgencia_motivo' => ($datos['urgencia'] ?? null) === 'autorizada' ? $datos['urgencia_motivo'] : null,
            ];
            $actual->fecha_recepcion = $recepcion;
            if ($actual->isDirty('fecha_recepcion') || array_diff_assoc($entrada, $anterior) !== [] || !$anterior) {
                $actual->datos_priorizacion = $entrada + [
                    'urgencia_autorizada_por' => $entrada['urgencia'] === 'autorizada' ? $request->user()->id : null,
                    'registrado_por' => $request->user()->id,
                    'registrado_en' => now()->toDateTimeString(),
                ];
                $actual->save();
                AuditoriaLog::registrar('Datos de priorización registrados', 'muestras', $actual->id);
            }
        });

        return back()->with('success', 'Datos de priorización guardados.');
    }

    public function manual(Request $request, Muestra $muestra, ColaPriorizacion $cola)
    {
        $datos = $request->validate([
            'accion' => ['required', 'in:asignar,retirar'],
            'prioridad' => ['nullable', 'required_if:accion,asignar', Rule::in(array_keys(MotorPriorizacion::NIVELES))],
            'motivo' => ['required', 'string', 'max:500'],
            'vence_en' => ['nullable', 'required_if:accion,asignar', 'date_format:Y-m-d\TH:i', 'after:now'],
        ]);
        $ahora = now()->toImmutable();

        DB::transaction(function () use ($cola, $muestra, $datos, $request, $ahora) {
            $actual = $cola->evaluar($muestra->id, $ahora);
            abort_unless($actual, 409, 'La muestra no está disponible para priorización.');
            $retirar = $datos['accion'] === 'retirar';
            if ($retirar) {
                abort_unless($actual->traza['manual']['vigente'] ?? false, 409, 'No hay un cambio manual vigente.');
            } else {
                abort_unless($actual->estado === 'procesable', 409, 'La muestra requiere revisión o ya no está en la cola.');
            }

            DB::table('priorizacion_cambios')->insert([
                'muestra_id' => $muestra->id,
                'usuario_id' => $request->user()->id,
                'anterior' => $actual->efectiva,
                'nueva' => $retirar ? $actual->calculada : $datos['prioridad'],
                'motivo' => $datos['motivo'],
                'registrado_en' => $ahora,
                'vence_en' => $retirar ? null : str_replace('T', ' ', $datos['vence_en']).':00',
            ]);
            $cola->evaluar($muestra->id, $ahora);
        });

        return back()->with('success', 'Cambio manual registrado.');
    }
}
