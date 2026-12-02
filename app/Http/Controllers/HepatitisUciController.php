<?php

namespace App\Http\Controllers;

use App\Libraries\RevisionClinica;
use App\Models\OrdenAnalisis;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class HepatitisUciController extends Controller
{
    private const CAMPOS = [
        'ALT' => 'ALT / TGP',
        'AST' => 'AST / TGO',
        'BIL' => 'Bilirrubina (BIL)',
    ];

    public function index()
    {
        return view('ml.index', [
            'campos' => self::CAMPOS,
            'modelo' => $this->modelo(),
            'seguimiento' => $this->seguimiento(),
        ]);
    }

    public function evaluar(Request $request)
    {
        $perfil = $request->validate(array_fill_keys(array_keys(self::CAMPOS), 'required|numeric|between:0,1000000'));
        $modelo = $this->modelo();
        if ($modelo === null) {
            return back()->withInput()->withErrors(['modelo' => 'El modelo UCI no está disponible.']);
        }

        $total = $modelo['intercepto'];
        foreach ($modelo['variables'] as $indice => $campo) {
            $estandarizado = ((float) $perfil[$campo] - $modelo['media'][$indice]) / $modelo['escala'][$indice];
            $total += $estandarizado * $modelo['coeficientes'][$indice];
        }

        return view('ml.index', [
            'campos' => self::CAMPOS,
            'modelo' => $modelo,
            'perfil' => $perfil,
            'puntaje' => 1 / (1 + exp(-$total)),
            'grupoHcv' => $total >= 0,
            'seguimiento' => $this->seguimiento(),
        ]);
    }

    private function seguimiento(): LengthAwarePaginator
    {
        $pruebas = fn ($query) => $query
            ->whereHas('tipoAnalisis', fn ($tipo) => $tipo->whereIn('nombre', [
                RevisionClinica::ANTICUERPOS, RevisionClinica::ARN,
            ]))
            ->whereHas('resultado', fn ($resultado) => $resultado->where('estado', 'Validado'));

        return OrdenAnalisis::query()
            ->whereHas('muestras', $pruebas)
            ->with(['paciente:id,nombre_completo', 'muestras' => fn ($query) =>
                $pruebas($query)->with(['tipoAnalisis', 'resultado'])])
            ->orderByDesc('fecha_solicitud')->orderByDesc('id')
            ->paginate(15, ['*'], 'seguimiento')
            ->fragment('seguimiento-vhc')
            ->through(function (OrdenAnalisis $orden) {
                $muestras = $orden->muestras->groupBy('tipoAnalisis.nombre');
                $anti = $muestras->get(RevisionClinica::ANTICUERPOS, collect());
                $arn = $muestras->get(RevisionClinica::ARN, collect());
                $anticuerpos = $anti->map(fn ($muestra) => mb_strtolower(trim($muestra->resultado->resultado)))->unique()->values();
                $lecturas = $arn->map(fn ($muestra) => mb_strtolower(trim($muestra->resultado->resultado)))->unique()->values();
                $estado = match (true) {
                    $lecturas->all() === ['detectado'] => 'ARN detectado',
                    $lecturas->all() === ['no detectado'] => 'ARN no detectado',
                    $lecturas->isNotEmpty() => 'Revisar resultados de ARN',
                    $anticuerpos->all() === ['reactivo'] => 'Anti-VHC reactivo · ARN pendiente',
                    $anticuerpos->all() === ['no reactivo'] => 'Anti-VHC no reactivo',
                    default => 'Revisar resultados de anti-VHC',
                };

                return compact('orden', 'anti', 'arn', 'estado');
            });
    }

    private function modelo(): ?array
    {
        $ruta = resource_path('ml/hcv_uci.json');
        if (!is_readable($ruta)) {
            return null;
        }

        $modelo = json_decode(file_get_contents($ruta) ?: '', true);

        return ($modelo['variables'] ?? null) === array_keys(self::CAMPOS) ? $modelo : null;
    }
}
