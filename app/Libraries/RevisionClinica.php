<?php

namespace App\Libraries;

use App\Models\Muestra;
use App\Models\Resultado;
use Illuminate\Support\Facades\Process;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException;

class RevisionClinica
{
    public const ANTICUERPOS = 'Anti-VHC';
    public const ARN = 'ARN del VHC';
    public const PERFIL = [
        'ALT (TGP)' => 'u/l',
        'AST (TGO)' => 'u/l',
        'Bilirrubina total' => 'mg/dl',
    ];

    public function anomalia(Muestra $muestra): ?string
    {
        $resultado = $muestra->resultado;
        $actual = $this->medicion($resultado?->resultado);
        if ($resultado?->estado !== 'Validado' || $resultado->fecha_validacion === null || $actual === null) {
            return null;
        }

        $historial = Resultado::query()
            ->where('estado', 'Validado')
            ->where('fecha_validacion', '<', $resultado->fecha_validacion)
            ->where('valores_referencia', $resultado->valores_referencia)
            ->whereHas('muestra', fn ($query) => $query
                ->where('tipo_analisis_id', $muestra->tipo_analisis_id)
                ->where('tipo_muestra', $muestra->tipo_muestra)
                ->where('orden_id', '!=', $muestra->orden_id))
            ->latest('fecha_validacion')->limit(500)->pluck('resultado')
            ->map(fn ($valor) => $this->medicion($valor))
            ->filter(fn ($medicion) => $medicion !== null && $medicion[1] === $actual[1])
            ->map(fn ($medicion) => $medicion[0])->values();

        if ($historial->count() < 30 || $historial->unique()->count() < 5) {
            return 'Historial comparable insuficiente para evaluar anomalías.';
        }

        try {
            $proceso = Process::timeout(8)->input(json_encode([
                'valor' => $actual[0],
                'historial' => $historial,
            ], JSON_THROW_ON_ERROR))->run([
                'python', base_path('python_busqueda/revision_clinica_ml.py'), 'anomalia',
            ]);
            $evaluacion = $proceso->successful() ? json_decode($proceso->output(), true) : null;
        } catch (ProcessTimedOutException | RuntimeException $e) {
            $evaluacion = null;
        }

        return match ($evaluacion['inusual'] ?? null) {
            true => 'Resultado inusual para este examen. Revisar junto con el rango de referencia.',
            false => 'Isolation Forest no marcó el resultado como inusual.',
            default => 'Evaluación de anomalías temporalmente no disponible.',
        };
    }

    public function hepatitis(Muestra $muestra): ?array
    {
        $pruebas = [self::ANTICUERPOS, self::ARN, ...array_keys(self::PERFIL)];
        if (!in_array($muestra->tipoAnalisis->nombre, $pruebas, true)) {
            return null;
        }

        $resultados = $muestra->orden->muestras()->with(['tipoAnalisis', 'resultado'])
            ->get()->filter(fn ($item) => $item->resultado?->estado === 'Validado')
            ->groupBy(fn ($item) => $item->tipoAnalisis->nombre);
        $lectura = function (string $nombre) use ($resultados): ?string {
            $muestras = $resultados->get($nombre);
            if ($muestras?->count() !== 1) {
                return null;
            }

            return trim(mb_strtolower($muestras->first()->resultado->resultado));
        };

        $anti = $lectura(self::ANTICUERPOS);
        $arn = $lectura(self::ARN);
        $estado = match (true) {
            $arn === 'detectado' => 'ARN del VHC detectable. Indica infección actual.',
            $arn === 'no detectado' => 'ARN del VHC no detectable en esta muestra.',
            $anti === 'reactivo' => 'Anti-VHC reactivo. Revisar si falta realizar o validar una prueba de ARN del VHC.',
            $anti === 'no reactivo' => 'Anti-VHC no reactivo. Si se sospecha exposición reciente, revisar la indicación de ARN del VHC.',
            default => 'Sin resultado específico concluyente en esta orden.',
        };

        $puntaje = null;
        if (!$resultados->has(self::ANTICUERPOS) && !$resultados->has(self::ARN)) {
            $perfil = [];
            foreach (self::PERFIL as $nombre => $unidad) {
                $medicion = $this->medicion($lectura($nombre));
                if ($medicion === null || $medicion[1] !== $unidad || $medicion[0] < 0) {
                    break;
                }
                $perfil[] = $medicion[0];
            }
            if (count($perfil) === count(self::PERFIL)) {
                $puntaje = $this->puntaje($perfil);
            }
        }

        return compact('estado', 'puntaje');
    }

    private function medicion(?string $valor): ?array
    {
        if (!preg_match('/^([+-]?\d+(?:[.,]\d{1,8})?)\s*([a-zA-Zµμ%][a-zA-Zµμ%\/0-9^]*)?$/u', trim($valor ?? ''), $partes)) {
            return null;
        }

        $numero = (float) str_replace(',', '.', $partes[1]);

        return is_finite($numero) ? [$numero, mb_strtolower($partes[2] ?? '')] : null;
    }

    private function puntaje(array $perfil): ?float
    {
        $ruta = storage_path('app/private/modelo_vhc.json');
        if (!is_readable($ruta)) {
            return null;
        }

        $modelo = json_decode(file_get_contents($ruta) ?: '', true);
        if (($modelo['version'] ?? null) !== 1
            || ($modelo['variables'] ?? null) !== ['alt_u_l', 'ast_u_l', 'bilirrubina_total_mg_dl']
            || !is_numeric($modelo['intercepto'] ?? null)) {
            return null;
        }

        $total = $modelo['intercepto'];
        foreach ($perfil as $indice => $valor) {
            $media = $modelo['media'][$indice] ?? null;
            $escala = $modelo['escala'][$indice] ?? null;
            $coeficiente = $modelo['coeficientes'][$indice] ?? null;
            if (!is_numeric($media) || !is_numeric($escala) || $escala <= 0 || !is_numeric($coeficiente)) {
                return null;
            }
            $total += $coeficiente * ($valor - $media) / $escala;
        }

        return is_finite($total) ? 1 / (1 + exp(-$total)) : null;
    }
}
