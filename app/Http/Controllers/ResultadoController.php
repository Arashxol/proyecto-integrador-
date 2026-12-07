<?php

namespace App\Http\Controllers;

use App\Models\OrdenAnalisis;
use App\Models\Resultado;
use App\Models\Muestra;
use App\Libraries\Validaciones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ResultadoController extends Controller {
    public function guardarResultadosOrden(Request $request, $orden_id) {
        $datos = $request->validate([
            'resultados' => ['required', 'array'],
            'resultados.*.valor' => ['required', 'string'],
            'resultados.*.interpretacion' => ['nullable', 'string'],
        ]);

        [$codigoOrden, $muestrasGuardadas] = DB::transaction(function () use ($orden_id, $datos) {
            $orden = OrdenAnalisis::query()->lockForUpdate()->findOrFail($orden_id);
            $muestrasGuardadas = [];

            foreach ($datos['resultados'] as $resultadoId => $entrada) {
                abort_unless(ctype_digit((string) $resultadoId), 404);
                $resultado = Resultado::with('muestra')
                    ->whereHas('muestra', fn ($consulta) => $consulta->where('orden_id', $orden->id))
                    ->findOrFail($resultadoId);
                $muestra = $resultado->muestra;

                $this->registrarResultado($muestra, $resultado, $entrada['valor'], $entrada['interpretacion'] ?? null);
                $muestrasGuardadas[$muestra->id] = $muestra->codigo_muestra;
            }

            $pendientes = $orden->muestras()->where('estado', '!=', 'Resultado Listo')->exists();
            $orden->update(['estado' => $pendientes ? 'En Proceso' : 'Completada']);

            return [$orden->codigo_orden, $muestrasGuardadas];
        });

        return redirect()->back()
            ->with('success', "Resultados de la orden {$codigoOrden} guardados y validados.")
            ->with('muestras_revision', $muestrasGuardadas);
    }

    public function guardarResultado(Request $request, $muestra_id) {
        $datos = $request->validate([
            'resultado' => ['required', 'string'],
            'interpretacion' => ['nullable', 'string'],
        ]);
        $muestra = Muestra::findOrFail($muestra_id);

        DB::transaction(function () use ($muestra, $datos) {
            $orden = OrdenAnalisis::query()->lockForUpdate()->findOrFail($muestra->orden_id);
            $resultado = $muestra->resultado()->firstOrNew();
            if (!$resultado->exists) {
                $resultado->valores_referencia = $muestra->tipoAnalisis->valores_referencia;
            }
            $this->registrarResultado($muestra, $resultado, $datos['resultado'], $datos['interpretacion'] ?? null);

            if (!$orden->muestras()->where('estado', '!=', 'Resultado Listo')->exists()) {
                $orden->update(['estado' => 'Completada']);
            }
        });

        return redirect()->back()
            ->with('success', 'Resultado guardado y validado correctamente.')
            ->with('muestras_revision', [$muestra->id => $muestra->codigo_muestra]);
    }

    private function registrarResultado(Muestra $muestra, Resultado $resultado, string $valor, ?string $interpretacion): void
    {
        $fecha = now();
        $resultado->fill([
            'resultado' => Validaciones::texto($valor),
            'interpretacion' => $interpretacion === null ? null : Validaciones::texto($interpretacion),
            'bioquimico_validador_id' => Auth::id(),
            'fecha_validacion' => $fecha,
            'estado' => 'Validado',
        ])->save();

        $muestra->update([
            'estado' => 'Resultado Listo',
            'tecnico_asignado_id' => Auth::id(),
            'fecha_analisis' => $fecha,
        ]);
    }

    public function imprimirResultado($muestra_id) {
        $muestra = Muestra::with(['orden.paciente', 'tipoAnalisis', 'resultado'])->findOrFail($muestra_id);

        if (Auth::user()->rol == 'Paciente') {
            $pacienteData = Auth::user()->fichaPaciente;
            if (!$pacienteData || $muestra->orden->paciente_id != $pacienteData->id) {
                abort(403, 'Privacidad Clínica: No tienes permiso para ver este resultado médico.');
            }
        }

        if ($muestra->resultado?->estado !== 'Validado') {
            return redirect()->back()->withErrors(['Aún no validado' => 'Este resultado médico aún está en proceso de validación por el Bioquímico.']);
        }

        return view('resultados.imprimir', compact('muestra'));
    }
}
