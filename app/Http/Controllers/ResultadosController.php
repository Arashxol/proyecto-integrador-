<?php

namespace App\Http\Controllers;

use App\Models\Resultado;
use App\Models\Paciente;
use App\Libraries\PDFGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ResultadosController extends Controller
{
    public function index(Request $request)
    {
        $query = Resultado::with(['muestra.orden.paciente', 'muestra.tipoAnalisis', 'bioquimico']);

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
                });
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

        $resultados = $query->latest()->paginate(20)->withQueryString();
        $total = Resultado::count();
        $validados = Resultado::where('estado', 'Validado')->count();
        $pendientes = Resultado::where('estado', 'Pendiente')->count();
        $rechazados = Resultado::where('estado', 'Rechazado')->count();
        $pacientes = Paciente::orderBy('nombre_completo')->get(['id', 'nombre_completo', 'ci']);

        return view('resultados.index', compact('resultados', 'total', 'validados', 'pendientes', 'rechazados', 'pacientes'));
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
        $emision = now();
        $folio = sprintf('RES-%05d-%s', $paciente->id, $emision->format('Ymd'));
        $filename = sprintf('resultados-%d-%s.pdf', $paciente->id, $emision->format('Ymd-His'));

        $html = view('resultados.exportar', compact('paciente', 'grupos', 'emision', 'folio'))->render();
        $pdf = new PDFGenerator();

        return response($pdf->render($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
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
