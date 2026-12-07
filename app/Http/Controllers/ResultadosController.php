<?php

namespace App\Http\Controllers;

use App\Models\Resultado;
use App\Models\Paciente;
use App\Libraries\PDFGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class ResultadosController extends Controller
{
    public function index(Request $request)
    {
        $query = Resultado::with(['muestra.orden.paciente', 'muestra.tipoAnalisis', 'bioquimico']);
        $this->filtrar($query, $request);

        $resultados = $query->latest()->paginate(20)->withQueryString();
        $total = Resultado::count();
        $validados = Resultado::where('estado', 'Validado')->count();
        $pendientes = Resultado::where('estado', 'Pendiente')->count();
        $rechazados = Resultado::where('estado', 'Rechazado')->count();
        $pacientes = Paciente::orderBy('nombre_completo')->get(['id', 'nombre_completo', 'ci']);

        return view('resultados.index', compact('resultados', 'total', 'validados', 'pendientes', 'rechazados', 'pacientes'));
    }

    private function filtrar(Builder $query, Request $request): void
    {
        if ($request->filled('buscar')) {
            $b = $request->buscar;
            $query->where(function($q) use ($b) {
                $q->whereHas('muestra.orden.paciente', function($p) use ($b) {
                    $p->where('nombre_completo', 'like', "%{$b}%")
                      ->orWhere('ci', 'like', "%{$b}%");
                })
                ->orWhereHas('muestra.orden', function($o) use ($b) {
                    $o->where('codigo_orden', 'like', "%{$b}%");
                })
                ->orWhereHas('muestra.tipoAnalisis', function($t) use ($b) {
                    $t->where('nombre', 'like', "%{$b}%");
                })
                ->orWhereHas('muestra', function ($muestra) use ($b) {
                    $muestra->where('codigo_muestra', 'like', "%{$b}%");
                });
                if (is_string($b) && ctype_digit($b)) {
                    $q->orWhere('resultados.id', (int) $b);
                }
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('paciente_id')) {
            $query->whereHas('muestra.orden', function($o) use ($request) {
                $o->where('paciente_id', $request->paciente_id);
            });
        }

        if ($request->filled('desde')) {
            $query->whereDate('created_at', '>=', $request->desde);
        }
        if ($request->filled('hasta')) {
            $query->whereDate('created_at', '<=', $request->hasta);
        }
    }

    public function paciente($id)
    {
        $paciente = Paciente::findOrFail($id);
        $grupos = $this->resultadosAgrupados($paciente);

        return view('resultados.paciente', compact('paciente', 'grupos'));
    }

    public function exportar($id)
    {
        $paciente = Paciente::findOrFail($id);
        $grupos = $this->resultadosAgrupados($paciente);
        $emision = now('America/La_Paz');
        $folio = sprintf('RES-%05d-%s', $paciente->id, $emision->format('Ymd'));
        $nombreSeguro = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $paciente->nombre_completo);
        $nombreSeguro = trim(mb_strcut($nombreSeguro ?? '', 0, 140, 'UTF-8'), '-') ?: 'paciente-'.$paciente->id;
        $nombreAscii = Str::slug($nombreSeguro) ?: 'paciente-'.$paciente->id;
        $fecha = $emision->format('Y-m-d');
        $disposition = HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            "resultados-{$nombreSeguro}-{$fecha}.pdf",
            "resultados-{$nombreAscii}-{$fecha}.pdf",
        );

        $html = view('resultados.exportar', compact('paciente', 'grupos', 'emision', 'folio'))->render();
        $pdf = new PDFGenerator();

        return response($pdf->render($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function resultadosAgrupados(Paciente $paciente)
    {
        return Resultado::with(['muestra.orden', 'muestra.tipoAnalisis', 'bioquimico'])
            ->whereHas('muestra.orden', fn ($query) => $query->where('paciente_id', $paciente->id))
            ->orderBy('id')
            ->get()
            ->filter(fn ($resultado) => $resultado->muestra?->orden && $resultado->muestra->tipoAnalisis)
            ->groupBy(function ($resultado) {
                $fecha = $resultado->muestra->orden->fecha_solicitud ?? 'sin-fecha';
                $hora = $resultado->muestra->fecha_recoleccion
                    ? Carbon::parse($resultado->muestra->fecha_recoleccion)->format('H:i')
                    : 'sin-hora';

                return $fecha.'|'.$hora;
            })
            ->sortKeys();
    }
}
