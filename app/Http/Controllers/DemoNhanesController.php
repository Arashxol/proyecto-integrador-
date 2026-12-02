<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DemoNhanesController extends Controller
{
    private const CAMPOS = [
        'alt_u_l' => 'ALT / TGP (U/L)',
        'ast_u_l' => 'AST / TGO (U/L)',
        'bilirrubina_total_mg_dl' => 'Bilirrubina total (mg/dL)',
    ];

    private const MODELO = 'app/private/nhanes/demo_nhanes.json';

    public function index()
    {
        return view('ml.nhanes', [
            'campos' => self::CAMPOS,
            'disponible' => is_readable(storage_path(self::MODELO)),
        ]);
    }

    public function evaluar(Request $request)
    {
        $perfil = $request->validate(array_fill_keys(array_keys(self::CAMPOS), 'required|numeric|between:0,1000000'));
        $ruta = storage_path(self::MODELO);
        if (!is_readable($ruta)) {
            return back()->withInput()->withErrors(['modelo' => 'Primero prepara los modelos NHANES.']);
        }

        $modelo = json_decode(file_get_contents($ruta) ?: '', true);
        if (!isset($modelo['anomalias'], $modelo['clasificador'], $modelo['metricas'])) {
            return back()->withInput()->withErrors(['modelo' => 'El archivo de modelos NHANES está incompleto. Vuelve a ejecutar el entrenamiento.']);
        }

        $alertas = [];
        $clasificador = $modelo['clasificador'];
        $total = $clasificador['intercepto'];
        foreach (array_keys(self::CAMPOS) as $indice => $campo) {
            $valor = (float) $perfil[$campo];
            // scikit-learn usa float32 al evaluar Isolation Forest.
            $valorBosque = unpack('fvalor', pack('f', $valor))['valor'];
            $intervalos = $modelo['anomalias'][$campo];
            $inusual = $intervalos['inicial'];
            foreach ($intervalos['cambios'] as $corte) {
                if ($valorBosque < $corte) {
                    break;
                }
                $inusual = !$inusual;
            }
            $alertas[$campo] = $inusual;
            $total += (($valor - $clasificador['media'][$indice]) / $clasificador['escala'][$indice])
                * $clasificador['coeficientes'][$indice];
        }

        return view('ml.nhanes', [
            'campos' => self::CAMPOS,
            'disponible' => true,
            'perfil' => $perfil,
            'evaluacion' => [
                'alertas' => $alertas,
                'puntaje' => 1 / (1 + exp(-$total)),
                'metricas' => $modelo['metricas'],
            ],
        ]);
    }
}
