<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;

/**
 * Vista del machine learning de detección de anomalías
 * (python_busqueda/deteccion_anomalias_ml.py - Isolation Forest).
 */
class MLAnomaliasController extends Controller
{
    private const SCRIPT = 'python_busqueda/deteccion_anomalias_ml.py';
    private const SALIDA = 'ml';

    public function index(Request $request)
    {
        $this->autorizar();

        $reporte = $this->leerReporte();
        $generado = $reporte['generado_en'] ?? null;
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:150'],
            'veredicto' => ['nullable', 'in:modelo,regla,normal'],
        ]);
        $buscar = $filtros['buscar'] ?? '';
        $veredicto = $filtros['veredicto'] ?? '';
        $resultadosFiltrados = collect($reporte['registros'] ?? [])->filter(function ($registro) use ($buscar, $veredicto) {
            $origen = $registro['origen'] ?? '';
            $estado = in_array($origen, ['modelo', 'regla'], true) ? $origen : 'normal';
            $coincide = $buscar === '' || mb_stripos($registro['examen'] ?? '', $buscar) !== false
                || str_contains((string) ($registro['resultado_id'] ?? ''), $buscar);

            return $coincide && ($veredicto === '' || $veredicto === $estado);
        });

        return view('ml.index', [
            'reporte' => $reporte,
            'generado' => $generado,
            'rutaScript' => self::SCRIPT,
            'filtros' => $filtros,
            'resultadosFiltrados' => $resultadosFiltrados,
        ]);
    }

    /**
     * Ejecuta el script Python y regenera JSON + gráficas.
     */
    public function ejecutar(Request $request)
    {
        $this->autorizar();

        $script = base_path(self::SCRIPT);
        if (!is_file($script)) {
            return response()->json([
                'exito' => false,
                'mensaje' => 'No se encontró el script del modelo: ' . self::SCRIPT,
            ], 500);
        }

        $salida = $this->ejecutarPython($script, public_path(self::SALIDA));

        AuditoriaLog::registrar(
            'Ejecución modelo ML de anomalías',
            'analisis_ml',
            null,
            'Ejecutado por: ' . Auth::user()->name . ' - ' . ($salida['ok'] ? 'Éxito' : 'Error')
        );

        $reporte = $this->leerReporte();

        $mensaje = $salida['ok']
            ? 'Análisis ML completado: ' . ($reporte['resumen']['anomalias'] ?? 0) . ' anomalía(s) detectada(s).'
            : 'El modelo terminó con errores. ' . $this->ultimaLinea($salida['texto']);

        return response()->json([
            'exito'   => $salida['ok'],
            'mensaje' => $mensaje,
            'salida'  => $salida['texto'],
            'resumen' => $reporte['resumen'] ?? null,
        ], $salida['ok'] ? 200 : 500);
    }

    /**
     * Comparativa entre dos resultados reales de la BD evaluados por el modelo.
     */
    public function comparar(Request $request)
    {
        $this->autorizar();

        $reporte = $this->leerReporte();
        if (!$reporte) {
            return redirect()->route('ml.index')->with('error', 'Primero ejecuta el análisis ML.');
        }

        $registros = collect($reporte['registros'] ?? []);
        $porId = $registros->keyBy('resultado_id');

        $idA = (int) $request->query('a', 0);
        $idB = (int) $request->query('b', 0);

        if (!$idA || !$porId->has($idA)) {
            $idA = (int) ($reporte['comparativa']['a']['resultado_id'] ?? $registros->first()['resultado_id'] ?? 0);
        }
        if (!$idB || !$porId->has($idB) || $idB === $idA) {
            $idB = (int) ($reporte['comparativa']['b']['resultado_id'] ?? 0);
            if (!$idB || $idB === $idA) {
                $idB = (int) optional($registros->firstWhere('resultado_id', '!=', $idA))['resultado_id'];
            }
        }

        $a = $porId->get($idA);
        $b = $porId->get($idB);

        if (!$a || !$b) {
            return redirect()->route('ml.index')->with('error', 'No se encontraron los resultados solicitados en el reporte ML.');
        }

        return view('ml.comparar', [
            'reporte'   => $reporte,
            'registros' => $registros,
            'a'         => $a,
            'b'         => $b,
            'graficoA'  => $this->graficoResultado($a),
            'graficoB'  => $this->graficoResultado($b),
            'mismoExamen' => ($a['examen'] ?? '') === ($b['examen'] ?? ''),
        ]);
    }

    // ------------------------------------------------------------------

    private function autorizar(): void
    {
        if (!in_array(Auth::user()->rol, ['Administrador', 'Bioquimico'])) {
            abort(403, 'No tiene permiso para acceder a esta sección.');
        }
    }

    private function leerReporte(): ?array
    {
        $ruta = public_path(self::SALIDA . '/anomalias_ml.json');
        if (!is_file($ruta)) {
            return null;
        }
        $contenido = file_get_contents($ruta);
        $datos = json_decode($contenido, true);

        return is_array($datos) ? $datos : null;
    }

    private function ejecutarPython(string $script, string $salidaDir): array
    {
        if (!is_dir($salidaDir)) {
            @mkdir($salidaDir, 0775, true);
        }

        $comandos = [
            ['python', $script, '--reporte', $salidaDir],
            ['py', $script, '--reporte', $salidaDir],
        ];

        $ultimo = ['ok' => false, 'texto' => 'No se pudo ejecutar Python.'];
        foreach ($comandos as $comando) {
            try {
                $resultado = Process::timeout(300)
                    ->env($this->entornoPython())
                    ->run($comando);

                $texto = $this->aUtf8(trim($resultado->output() . "\n" . $resultado->errorOutput()));
                $ok = $resultado->successful() && is_file($salidaDir . '/anomalias_ml.json');

                $ultimo = ['ok' => $ok, 'texto' => $texto];
                if ($ok) {
                    return $ultimo;
                }
            } catch (\Throwable $e) {
                $ultimo = ['ok' => false, 'texto' => $e->getMessage()];
            }
        }

        return $ultimo;
    }

    private function ultimaLinea(string $texto): string
    {
        $lineas = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $texto)));

        return $lineas ? 'Detalle: ' . end($lineas) : 'Revisa la salida del proceso.';
    }

    /**
     * Entorno completo para el proceso Python. En Windows el proceso hijo
     * necesita SystemRoot/WINDIR/PATH para inicializar Winsock; si se le pasa
     * un entorno parcial, matplotlib/joblib fallan con WinError 10106.
     */
    private function entornoPython(): array
    {
        $base = [];
        foreach ([$_SERVER, $_ENV] as $fuente) {
            foreach ($fuente as $clave => $valor) {
                if (is_string($clave) && (is_string($valor) || is_numeric($valor))) {
                    $base[$clave] = (string) $valor;
                }
            }
        }

        $windows = $base['SYSTEMROOT'] ?? getenv('SYSTEMROOT') ?: 'C:\\Windows';

        return array_merge($base, [
            'MPLBACKEND'       => 'Agg',
            'PYTHONIOENCODING' => 'utf-8',
            'PYTHONUTF8'       => '1',
            'SYSTEMROOT'       => $windows,
            'WINDIR'           => $base['WINDIR'] ?? $windows,
            'SYSTEMDRIVE'      => $base['SYSTEMDRIVE'] ?? 'C:',
            'PATH'             => $base['PATH'] ?? (string) getenv('PATH'),
            'TEMP'             => $base['TEMP'] ?? sys_get_temp_dir(),
            'TMP'              => $base['TMP'] ?? sys_get_temp_dir(),
        ]);
    }

    private function aUtf8(string $texto): string
    {
        if ($texto === '' || mb_check_encoding($texto, 'UTF-8')) {
            return $texto;
        }

        $convertido = @iconv('Windows-1252', 'UTF-8//IGNORE', $texto);
        if ($convertido !== false) {
            return $convertido;
        }

        return mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
    }

    /**
     * Gráfico de un solo resultado: valor frente a su rango de referencia y score.
     */
    private function graficoResultado(array $r): string
    {
        $ancho = 560;
        $alto = 150;

        $val  = $r['val'] !== null ? (float) $r['val'] : 0.0;
        $rmin = $r['rmin'] !== null ? (float) $r['rmin'] : $val;
        $rmax = $r['rmax'] !== null ? (float) $r['rmax'] : $val;

        $lo = min($val, $rmin, $rmax);
        $hi = max($val, $rmin, $rmax);
        $margen = max(($hi - $lo) * 0.25, 0.5);
        $lo -= $margen;
        $hi += $margen;

        $x = fn (float $v) => 50 + (($v - $lo) / max($hi - $lo, 0.0001)) * 460;

        $fueraRango = ($r['desvio_relativo'] ?? 0) > 1;
        $color = $fueraRango ? '#dc2626' : '#2563eb';
        $anchoBanda = max(4, $x($rmax) - $x($rmin));

        $svg  = '<svg viewBox="0 0 ' . $ancho . ' ' . $alto . '" width="100%" style="max-width:' . $ancho . 'px" role="img">';
        $svg .= '<rect width="' . $ancho . '" height="' . $alto . '" fill="#ffffff" rx="10"/>';
        $svg .= '<line x1="50" y1="62" x2="510" y2="62" stroke="#e2e8f0" stroke-width="2"/>';
        $svg .= '<rect x="' . $x($rmin) . '" y="50" width="' . $anchoBanda . '" height="24" rx="5" fill="#bbf7d0" stroke="#86efac"/>';
        $svg .= '<line x1="' . $x($val) . '" y1="36" x2="' . $x($val) . '" y2="88" stroke="' . $color . '" stroke-dasharray="3 3"/>';
        $svg .= '<circle cx="' . $x($val) . '" cy="62" r="8" fill="' . $color . '"/>';
        $svg .= '<text x="' . $x($val) . '" y="28" font-size="11" font-weight="700" fill="' . $color . '" text-anchor="middle">' . e($this->numero($val)) . '</text>';
        $svg .= '<text x="' . $x($rmin) . '" y="94" font-size="9" fill="#64748b" text-anchor="middle">' . e($this->numero($rmin)) . '</text>';
        $svg .= '<text x="' . $x($rmax) . '" y="94" font-size="9" fill="#64748b" text-anchor="middle">' . e($this->numero($rmax)) . '</text>';
        $svg .= '<text x="50" y="120" font-size="10" fill="#475569">Score: ' . ($r['score'] !== null ? number_format((float) $r['score'], 4) : '—') . '</text>';
        $svg .= '<text x="510" y="120" font-size="10" font-weight="600" fill="' . $color . '" text-anchor="end">' . ($fueraRango ? 'FUERA DE RANGO' : 'DENTRO DEL RANGO') . '</text>';
        $svg .= '<text x="50" y="138" font-size="9" fill="#94a3b8">La barra verde es el rango de referencia; el punto es el valor del resultado.</text>';
        $svg .= '</svg>';

        return $svg;
    }

    private function numero(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
    }
}
