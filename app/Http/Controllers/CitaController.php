<?php

namespace App\Http\Controllers;

use App\Models\Cita;
use App\Models\Paciente;
use App\Models\AuditoriaLog;
use App\Libraries\Validaciones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CitaController extends Controller
{
    private const TIPOS = ['Toma de muestra', 'Entrega de resultados', 'Consulta', 'Control'];

    public function misCitas(Request $request)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', 'in:Pendiente,Confirmada,Cancelada,Completada'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $paciente = Paciente::where('email', Auth::user()->email)->first();
        $citas = collect();
        if ($paciente) {
            $citas = Cita::where('paciente_id', $paciente->id)
                ->when($filtros['estado'] ?? null, fn ($query, $estado) => $query->where('estado', $estado))
                ->when($filtros['fecha'] ?? null, fn ($query, $fecha) => $query->where('fecha', $fecha))
                ->orderByDesc('fecha')->orderByDesc('hora')->orderByDesc('id')
                ->paginate(15)->withQueryString();
        }
        return view('paciente.citas', compact('paciente', 'citas', 'filtros'));
    }

    public function agendar(Request $request)
    {
        $validacion = Validaciones::validarCita($request->all());
        if(!$validacion['valido']) {
            return redirect()->back()->withErrors($validacion['errores'])->withInput();
        }
        $datos = $validacion['datos'];

        $paciente = Paciente::where('email', Auth::user()->email)->first();
        if (!$paciente) {
            return redirect()->back()->withErrors(['No se encontró ficha de paciente vinculada a tu correo. Contacta recepción.']);
        }

        $cita = Cita::create([
            'paciente_id' => $paciente->id,
            'user_id' => Auth::id(),
            'fecha' => $datos['fecha'],
            'hora' => $datos['hora'],
            'tipo' => $datos['tipo'],
            'motivo' => $datos['motivo'],
            'estado' => 'Pendiente',
        ]);

        AuditoriaLog::registrar('Paciente agendó cita', 'citas', $cita->id, $datos['tipo'].' '.$datos['fecha'].' '.$datos['hora']);
        return redirect()->back()->with('success', 'Cita agendada para '.$datos['fecha'].' a las '.$datos['hora'].'. Estado: Pendiente de confirmación.');
    }

    public function cancelar($id)
    {
        $cita = Cita::findOrFail($id);
        $paciente = Paciente::where('email', Auth::user()->email)->first();
        $esDueno = $paciente && $cita->paciente_id === $paciente->id;
        $esAdmin = in_array(Auth::user()->rol, ['Administrador','Recepcionista']);
        if (!$esDueno && !$esAdmin) abort(403);
        $cita->estado = 'Cancelada';
        $cita->save();
        AuditoriaLog::registrar('Cancelación cita', 'citas', $cita->id);
        return redirect()->back()->with('success', 'Cita cancelada.');
    }

    public function index(Request $request)
    {
        $q = Cita::with(['paciente','user'])->latest();
        if ($request->filled('fecha')) $q->whereDate('fecha', $request->fecha);
        if ($request->filled('estado')) $q->where('estado', $request->estado);
        if ($request->filled('buscar')) {
            $b = $request->buscar;
            $q->whereHas('paciente', fn($qq)=> $qq->where('nombre_completo','like',"%$b%")->orWhere('ci','like',"%$b%"));
        }
        $citas = $q->paginate(20)->withQueryString();
        $pacientes = Paciente::orderBy('nombre_completo')->get(['id', 'nombre_completo', 'ci']);
        $tipos = self::TIPOS;

        return view('admin.citas', compact('citas', 'pacientes', 'tipos'));
    }

    public function crear(Request $request)
    {
        $datos = $request->validate([
            'paciente_id' => ['required', 'integer', Rule::exists('pacientes', 'id')],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'hora' => ['required', 'date_format:H:i'],
            'tipo' => ['required', Rule::in(self::TIPOS)],
            'estado' => ['required', Rule::in(['Pendiente', 'Confirmada'])],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ], [
            'paciente_id.required' => 'Selecciona un paciente.',
            'paciente_id.exists' => 'El paciente seleccionado ya no está disponible.',
            'fecha.after_or_equal' => 'La fecha de la cita debe ser hoy o posterior.',
        ]);

        DB::transaction(function () use ($datos) {
            $cita = Cita::create($datos);
            AuditoriaLog::registrar('Cita agendada por el personal', 'citas', $cita->id);
        });

        return redirect()->route('citas.index')->with('success', 'Cita agendada correctamente.');
    }

    public function actualizarEstado(Request $request, $id)
    {
        $request->validate(['estado' => 'required|in:Pendiente,Confirmada,Cancelada,Completada']);
        $cita = Cita::findOrFail($id);
        $cita->estado = $request->estado;
        $cita->observaciones = $request->observaciones ?? $cita->observaciones;
        $cita->save();
        AuditoriaLog::registrar('Actualización estado cita: '.$request->estado, 'citas', $cita->id);
        return redirect()->back()->with('success', 'Cita actualizada a '.$request->estado);
    }
}
