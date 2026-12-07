<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaLog;
use App\Models\TipoAnalisis;
use App\Services\Priorizacion\ColaPriorizacion;
use App\Services\Priorizacion\MotorPriorizacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReglasPrioridadController extends Controller
{
    public function index(ColaPriorizacion $cola, MotorPriorizacion $motor)
    {
        $config = $cola->configuracion();
        $reglas = $motor->catalogo($config['parametros']);
        $examenes = TipoAnalisis::orderBy('nombre')->pluck('nombre', 'id');

        return view('priorizacion.reglas', compact('config', 'reglas', 'examenes'));
    }

    public function parametros(Request $request, ColaPriorizacion $cola)
    {
        $datos = $request->validate([
            'version' => ['required', 'integer'],
            'desempate' => ['required', 'in:recepcion,entrega'],
            'activas' => ['nullable', 'array'],
            'activas.*' => [Rule::in(MotorPriorizacion::REGLAS_CONFIGURABLES)],
            'aviso_entrega' => ['nullable', 'integer', 'min:1', 'max:525600'],
            'fuente_plazo' => ['nullable', 'string', 'max:500'],
            'espera_maxima' => ['nullable', 'integer', 'min:1', 'max:525600'],
            'prioridad_espera' => ['nullable', 'in:preferente,urgente'],
            'fuente_espera' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $cola, $datos) {
            $config = $cola->configuracion(bloquear: true);
            abort_unless($config['version'] === (int) $datos['version'], 409, 'La configuración cambió. Recarga el formulario.');
            $actual = $config['parametros'];
            $nuevo = $actual;
            $nuevo['activas'] = array_map(fn ($codigo) => in_array($codigo, $datos['activas'] ?? [], true), array_combine(
                MotorPriorizacion::REGLAS_CONFIGURABLES, MotorPriorizacion::REGLAS_CONFIGURABLES
            ));
            $campos = [
                'ORD-01' => ['desempate'],
                'CON-01' => [],
                'CON-02' => [],
                'PLA-01' => ['aviso_entrega', 'fuente_plazo'],
                'ESP-01' => ['espera_maxima', 'prioridad_espera', 'fuente_espera'],
            ];
            $cambiadas = [];
            foreach ($campos as $codigo => $nombres) {
                $cambio = ($actual['activas'][$codigo] ?? false) !== ($nuevo['activas'][$codigo] ?? false);
                foreach ($nombres as $campo) {
                    $valor = $datos[$campo] ?? null;
                    $valor = in_array($campo, ['aviso_entrega', 'espera_maxima'], true) && $valor !== null ? (int) $valor : $valor;
                    $previo = $actual[$campo] ?? ($campo === 'desempate' ? 'recepcion' : null);
                    $cambio = $cambio || $previo !== $valor;
                    $nuevo[$campo] = $valor;
                }
                if ($cambio) {
                    $cambiadas[] = $codigo;
                }
            }

            $this->validarActivas($nuevo);
            if ($cambiadas !== []) {
                $this->guardar($config, $nuevo, $cambiadas, $request->user()->id);
            }
        });

        return back()->with('success', 'Parámetros guardados. La cola reevaluará las muestras pendientes.');
    }

    public function protocolo(Request $request, ColaPriorizacion $cola)
    {
        $datos = $request->validate([
            'version' => ['required', 'integer'],
            'examen' => ['required', 'exists:tipos_analisis,id'],
            'tipo' => ['required', Rule::in(MotorPriorizacion::TIPOS)],
            'accion' => ['required', 'in:guardar,retirar'],
            'base' => ['nullable', 'required_if:accion,guardar', 'in:recepcion,recoleccion'],
            'limite' => ['nullable', 'required_if:accion,guardar', 'integer', 'min:1', 'max:525600'],
            'aviso' => ['nullable', 'integer', 'min:1', 'lt:limite'],
            'prioridad' => ['nullable', 'required_with:aviso', 'in:preferente,urgente'],
            'fuente' => ['nullable', 'required_if:accion,guardar', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $cola, $datos) {
            $config = $cola->configuracion(bloquear: true);
            abort_unless($config['version'] === (int) $datos['version'], 409, 'La configuración cambió. Recarga el formulario.');
            $nuevo = $config['parametros'];
            $clave = $datos['examen'].'|'.$datos['tipo'];
            $anterior = $nuevo['protocolos'][$clave] ?? null;
            if ($datos['accion'] === 'retirar') {
                if (!$anterior) {
                    return;
                }
                unset($nuevo['protocolos'][$clave]);
                if (empty($nuevo['protocolos'])) {
                    $nuevo['activas']['CON-01'] = false;
                }
                if (!$this->hayVentana($nuevo)) {
                    $nuevo['activas']['CON-02'] = false;
                }
            } else {
                $protocolo = [
                    'base' => $datos['base'], 'limite' => (int) $datos['limite'],
                    'aviso' => isset($datos['aviso']) ? (int) $datos['aviso'] : null,
                    'prioridad' => isset($datos['aviso']) ? $datos['prioridad'] : null,
                    'fuente' => $datos['fuente'],
                ];
                if ($anterior && array_intersect_key($anterior, $protocolo) === $protocolo) {
                    return;
                }
                $nuevo['protocolos'][$clave] = $protocolo + [
                    'version' => $config['version'] + 1,
                    'usuario_id' => $request->user()->id, 'fecha' => now()->toDateTimeString(),
                ];
                if (!$this->hayVentana($nuevo)) {
                    $nuevo['activas']['CON-02'] = false;
                }
            }

            $this->guardar($config, $nuevo, ['CON-01', 'CON-02'], $request->user()->id);
        });

        return back()->with('success', 'Protocolo actualizado.');
    }

    private function hayVentana(array $parametros): bool
    {
        return collect($parametros['protocolos'] ?? [])->contains(fn ($protocolo) => isset($protocolo['aviso']));
    }

    private function validarActivas(array $parametros): void
    {
        $activas = $parametros['activas'];
        if ($activas['CON-01'] && empty($parametros['protocolos'])) {
            throw ValidationException::withMessages(['activas' => 'Registra un protocolo aprobado para habilitar conservación vencida.']);
        }
        if ($activas['CON-02'] && (!$activas['CON-01'] || !$this->hayVentana($parametros))) {
            throw ValidationException::withMessages(['activas' => 'Para habilitar proximidad a conservación, activa conservación vencida y registra una ventana aprobada.']);
        }
        if ($activas['PLA-01'] && (!isset($parametros['aviso_entrega']) || empty($parametros['fuente_plazo']))) {
            throw ValidationException::withMessages(['aviso_entrega' => 'Indica la ventana y la fuente aprobada del plazo de entrega.']);
        }
        if ($activas['ESP-01'] && (!isset($parametros['espera_maxima'], $parametros['prioridad_espera']) || empty($parametros['fuente_espera']))) {
            throw ValidationException::withMessages(['espera_maxima' => 'Indica el umbral, la prioridad y la fuente aprobada de la espera.']);
        }
    }

    private function guardar(array $config, array $parametros, array $reglas, int $usuario): void
    {
        $fecha = now();
        foreach ($reglas as $codigo) {
            $parametros['metadatos'][$codigo] = [
                'version' => ($parametros['metadatos'][$codigo]['version'] ?? 1) + 1,
                'fecha' => $fecha->toDateTimeString(),
                'usuario_id' => $usuario,
            ];
        }
        DB::table('priorizacion_configuracion')->where('id', 1)->update([
            'version' => $config['version'] + 1,
            'parametros' => json_encode($parametros, JSON_THROW_ON_ERROR),
            'updated_at' => $fecha,
        ]);
        AuditoriaLog::registrar('Configuración de priorización actualizada', 'priorizacion_configuracion', 1, json_encode([
            'version' => $config['version'] + 1, 'reglas' => $reglas,
            'anterior' => $config['parametros'], 'nueva' => $parametros,
        ], JSON_THROW_ON_ERROR));
    }
}
