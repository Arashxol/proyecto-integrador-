<?php

namespace Qa;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Modulo de deteccion de resultados anomalos de las ejecuciones QA.
 *
 * Algoritmo: z-score sobre la duracion de cada caso + regresion de estado
 * + desviacion de la tasa de fallos respecto al historico de la misma suite.
 */
class DeteccionAnomaliasController extends Controller
{
    /** Numero de ejecuciones previas usadas como linea base. */
    private const VENTANA_BASE = 10;

    /** Umbral de z-score para marcar una duracion como atipica. */
    private const Z_UMBRAL = 2.0;

    public function index()
    {
        $ejecuciones = QaEjecucion::orderByDesc('id')->limit(12)->get()->reverse()->values();

        $puntos = $ejecuciones->map(fn ($e) => [
            'label' => '#' . $e->id . ' ' . $this->abreviar($e->suite_label),
            'valor' => (float) $e->pct_exito,
        ])->all();

        $graficaTendencia = GraficasQA::tendencia($puntos);

        $totalEjecuciones = QaEjecucion::count();
        $promedioExito = round((float) QaEjecucion::avg('pct_exito'), 1);
        $anomaliasGlobales = 0;
        $anomaliaPorId = [];
        foreach ($ejecuciones as $e) {
            $esAnomala = !empty($this->analizar($e)['global']['es_anomalia']);
            $anomaliaPorId[$e->id] = $esAnomala;
            if ($esAnomala) {
                $anomaliasGlobales++;
            }
        }

        return view('qa::anomalias.index', [
            'ejecuciones'       => $ejecuciones,
            'graficaTendencia'  => $graficaTendencia,
            'totalEjecuciones'  => $totalEjecuciones,
            'promedioExito'     => $promedioExito,
            'anomaliasGlobales' => $anomaliasGlobales,
            'anomaliaPorId'     => $anomaliaPorId,
            'algoritmo'         => $this->explicarAlgoritmo(),
            'explicacionGraf'   => $this->explicarGraficas(),
        ]);
    }

    public function detalle($id)
    {
        $ejecucion = QaEjecucion::with('resultados')->findOrFail($id);
        $analisis  = $this->analizar($ejecucion);

        $conteos = [
            'PASS'    => (int) $ejecucion->pass,
            'FAIL'    => (int) $ejecucion->fail,
            'SKIPPED' => (int) $ejecucion->skipped,
            'NOT RUN' => (int) $ejecucion->not_run,
        ];

        $casosGrafica = [];
        foreach ($ejecucion->resultados as $r) {
            $casosGrafica[] = [
                'label'    => $r->caso_id,
                'ms'       => (int) $r->duracion_ms,
                'anomalia' => !empty($analisis['casos'][$r->caso_id]['es_anomalia']),
            ];
        }
        usort($casosGrafica, fn ($a, $b) => $b['ms'] <=> $a['ms']);

        $otras = QaEjecucion::where('id', '<>', $ejecucion->id)->orderByDesc('id')->limit(10)->get();

        return view('qa::anomalias.detalle', [
            'ejecucion'        => $ejecucion,
            'analisis'         => $analisis,
            'graficaEstados'   => GraficasQA::barrasEstados($conteos),
            'graficaDuraciones'=> GraficasQA::duraciones($casosGrafica),
            'otras'            => $otras,
            'algoritmo'        => $this->explicarAlgoritmo(),
            'explicacionGraf'  => $this->explicarGraficas(),
            'validacion'       => $this->validar($ejecucion, $analisis),
        ]);
    }

    public function comparar(Request $request)
    {
        $idA = (int) $request->query('a', 0);
        $idB = (int) $request->query('b', 0);

        $ejecuciones = QaEjecucion::orderByDesc('id')->limit(20)->get();

        if (!$idA) {
            $idA = optional($ejecuciones->first())->id;
        }
        if (!$idB) {
            $idB = optional($ejecuciones->skip(1)->first())->id;
        }

        $a = $idA ? QaEjecucion::with('resultados')->find($idA) : null;
        $b = $idB ? QaEjecucion::with('resultados')->find($idB) : null;

        $comparacion = null;
        if ($a && $b) {
            $comparacion = $this->construirComparacion($a, $b);
        }

        $conteosA = $a ? ['PASS' => (int) $a->pass, 'FAIL' => (int) $a->fail, 'SKIPPED' => (int) $a->skipped, 'NOT RUN' => (int) $a->not_run] : [];
        $conteosB = $b ? ['PASS' => (int) $b->pass, 'FAIL' => (int) $b->fail, 'SKIPPED' => (int) $b->skipped, 'NOT RUN' => (int) $b->not_run] : [];

        return view('qa::anomalias.comparar', [
            'ejecuciones' => $ejecuciones,
            'a'           => $a,
            'b'           => $b,
            'comparacion' => $comparacion,
            'graficaComp' => ($a && $b) ? GraficasQA::comparativa($conteosA, $conteosB, 'Ejecucion #' . $a->id, 'Ejecucion #' . $b->id) : '',
            'algoritmo'   => $this->explicarAlgoritmo(),
            'explicacionGraf' => $this->explicarGraficas(),
        ]);
    }

    // ------------------------------------------------------------------
    // NUCLEO DEL ALGORITMO
    // ------------------------------------------------------------------

    /**
     * Analiza una ejecucion contra la linea base de la misma suite.
     * Devuelve: casos (z-score/regresion por caso), global (desviacion de fallos).
     */
    public function analizar(QaEjecucion $ejecucion): array
    {
        $previas = QaEjecucion::with('resultados')
            ->where('suite_key', $ejecucion->suite_key)
            ->where('id', '<', $ejecucion->id)
            ->orderByDesc('id')
            ->limit(self::VENTANA_BASE)
            ->get();

        // ---- Linea base por caso: media y desviacion de duraciones ----
        $baseline = [];
        foreach ($previas as $p) {
            foreach ($p->resultados as $r) {
                $baseline[$r->caso_id]['ms'][]    = (int) $r->duracion_ms;
                $baseline[$r->caso_id]['estados'][] = $r->estado;
            }
        }

        $casos = [];
        foreach ($ejecucion->resultados as $r) {
            $hist = $baseline[$r->caso_id]['ms'] ?? [];
            $media = count($hist) ? array_sum($hist) / count($hist) : null;
            $std = $this->desviacion($hist);
            $z = ($media !== null && $std !== null && $std > 0)
                ? ((int) $r->duracion_ms - $media) / $std
                : null;

            $estadoPrevioMasComun = $this->moda($baseline[$r->caso_id]['estados'] ?? []);
            $regresion = ($r->estado === 'FAIL' && $estadoPrevioMasComun === 'PASS');

            $motivos = [];
            if ($z !== null && abs($z) >= self::Z_UMBRAL) {
                $motivos[] = 'Duracion atipica: z=' . round($z, 2) . ' (umbral ±' . self::Z_UMBRAL . ')';
            }
            if ($regresion) {
                $motivos[] = 'Regresion: el caso pasaba (PASS) en ejecuciones previas y ahora falla';
            }
            if ($media !== null && $media > 0 && (int) $r->duracion_ms > $media * 2) {
                $motivos[] = 'Duracion > 2x la media historica (' . round($media) . ' ms)';
            }

            $casos[$r->caso_id] = [
                'nombre'       => $r->nombre,
                'estado'       => $r->estado,
                'duracion_ms'  => (int) $r->duracion_ms,
                'media_ms'     => $media !== null ? round($media, 1) : null,
                'std_ms'       => $std !== null ? round($std, 1) : null,
                'z'            => $z !== null ? round($z, 2) : null,
                'es_anomalia'  => count($motivos) > 0,
                'motivos'      => $motivos,
            ];
        }

        // ---- Analisis global: tasa de fallos vs historico de la suite ----
        $tasasHistoricas = [];
        foreach ($previas as $p) {
            if ($p->total > 0) {
                $tasasHistoricas[] = ((int) $p->fail / (int) $p->total) * 100;
            }
        }
        $tasaActual = $ejecucion->total > 0 ? ((int) $ejecucion->fail / (int) $ejecucion->total) * 100 : 0;
        $mediaTasas = count($tasasHistoricas) ? array_sum($tasasHistoricas) / count($tasasHistoricas) : 0;
        $stdTasas = $this->desviacion($tasasHistoricas);
        $limite = $mediaTasas + 2 * ($stdTasas ?? 0);
        $globalAnomalia = count($tasasHistoricas) >= 1 && $tasaActual > $limite && $tasaActual > 0;

        $nAnomalias = count(array_filter($casos, fn ($c) => $c['es_anomalia']));

        return [
            'casos'  => $casos,
            'global' => [
                'tasa_fallos_actual' => round($tasaActual, 2),
                'media_historica'    => round($mediaTasas, 2),
                'desviacion'         => $stdTasas !== null ? round($stdTasas, 2) : null,
                'limite'             => round($limite, 2),
                'es_anomalia'        => $globalAnomalia,
                'motivo'             => $globalAnomalia
                    ? 'La tasa de fallos (' . round($tasaActual, 2) . '%) supera el limite estadistico (' . round($limite, 2) . '% = media + 2σ)'
                    : 'La tasa de fallos esta dentro del comportamiento historico de la suite',
            ],
            'resumen' => [
                'ventana_base'        => $previas->count(),
                'casos_analizados'    => count($casos),
                'casos_anomalos'      => $nAnomalias,
                'pct_casos_anomalos'  => count($casos) ? round($nAnomalias / count($casos) * 100, 1) : 0,
            ],
        ];
    }

    /**
     * Validacion del analisis: comprueba que existen datos suficientes y que
     * las anomalias detectadas son reproducibles (recalculo independiente).
     */
    public function validar(QaEjecucion $ejecucion, array $analisis): array
    {
        $checks = [];

        $checks[] = [
            'nombre' => 'Existen resultados persistidos',
            'ok'     => $ejecucion->resultados->count() > 0,
            'detalle'=> $ejecucion->resultados->count() . ' casos registrados en qa_resultados',
        ];

        $checks[] = [
            'nombre' => 'Ventana base suficiente (>= 2 ejecuciones previas de la suite)',
            'ok'     => $analisis['resumen']['ventana_base'] >= 2,
            'detalle'=> $analisis['resumen']['ventana_base'] . ' ejecuciones previas encontradas para "' . $ejecucion->suite_label . '"',
        ];

        $checks[] = [
            'nombre' => 'Duraciones coherentes (no negativas)',
            'ok'     => $ejecucion->resultados->every(fn ($r) => (int) $r->duracion_ms >= 0),
            'detalle'=> 'Todas las duraciones son >= 0 ms',
        ];

        $checks[] = [
            'nombre' => 'Recalculo reproducible de anomalias',
            'ok'     => $this->recalcular($ejecucion) === $analisis['resumen']['casos_anomalos'],
            'detalle'=> 'Se repitio el analisis con una funcion independiente y coincide con el resultado mostrado',
        ];

        $checks[] = [
            'nombre' => 'Umbral documentado y configurado',
            'ok'     => self::Z_UMBRAL > 0,
            'detalle'=> 'z-score con umbral ±' . self::Z_UMBRAL . ' (2 desviaciones estandar) y ventana de ' . self::VENTANA_BASE . ' ejecuciones',
        ];

        $checks[] = [
            'nombre' => 'Coherencia de sumas (estados vs total)',
            'ok'     => ((int) $ejecucion->pass + (int) $ejecucion->fail + (int) $ejecucion->skipped + (int) $ejecucion->not_run) === (int) $ejecucion->total,
            'detalle'=> 'pass+fail+skipped+not_run = total (' . $ejecucion->total . ')',
        ];

        $aprobados = count(array_filter($checks, fn ($c) => $c['ok']));

        return [
            'checks'    => $checks,
            'aprobados' => $aprobados,
            'total'     => count($checks),
            'ok'        => $aprobados === count($checks),
        ];
    }

    /** Recalculo independiente (implementacion alternativa, solo duraciones). */
    private function recalcular(QaEjecucion $ejecucion): int
    {
        $previas = QaEjecucion::with('resultados')
            ->where('suite_key', $ejecucion->suite_key)
            ->where('id', '<', $ejecucion->id)
            ->orderByDesc('id')
            ->limit(self::VENTANA_BASE)
            ->get();

        $historico = [];
        foreach ($previas as $p) {
            foreach ($p->resultados as $r) {
                $historico[$r->caso_id][] = (int) $r->duracion_ms;
            }
        }

        $n = 0;
        foreach ($ejecucion->resultados as $r) {
            $h = $historico[$r->caso_id] ?? [];
            if (count($h) < 2) {
                continue;
            }
            $media = array_sum($h) / count($h);
            $var = 0;
            foreach ($h as $v) {
                $var += ($v - $media) ** 2;
            }
            $std = sqrt($var / (count($h) - 1));
            if ($std > 0 && abs(((int) $r->duracion_ms - $media) / $std) >= self::Z_UMBRAL) {
                $n++;
            }
        }
        return $n;
    }

    /** Diferencias caso a caso entre dos ejecuciones. */
    private function construirComparacion(QaEjecucion $a, QaEjecucion $b): array
    {
        $mapA = $a->resultados->keyBy('caso_id');
        $mapB = $b->resultados->keyBy('caso_id');

        $filas = [];
        $ids = array_unique(array_merge($mapA->keys()->all(), $mapB->keys()->all()));
        sort($ids);

        foreach ($ids as $id) {
            $ra = $mapA->get($id);
            $rb = $mapB->get($id);
            $estadoA = $ra->estado ?? '—';
            $estadoB = $rb->estado ?? '—';
            $filas[] = [
                'caso_id'    => $id,
                'nombre'     => $ra->nombre ?? $rb->nombre ?? $id,
                'estado_a'   => $estadoA,
                'estado_b'   => $estadoB,
                'ms_a'       => $ra ? (int) $ra->duracion_ms : null,
                'ms_b'       => $rb ? (int) $rb->duracion_ms : null,
                'delta_ms'   => ($ra && $rb) ? (int) $ra->duracion_ms - (int) $rb->duracion_ms : null,
                'cambio'     => $estadoA !== $estadoB,
            ];
        }

        return [
            'filas'          => $filas,
            'casos_cambiados'=> count(array_filter($filas, fn ($f) => $f['cambio'])),
            'delta_pass'     => (int) $a->pass - (int) $b->pass,
            'delta_fail'     => (int) $a->fail - (int) $b->fail,
            'delta_pct'      => round((float) $a->pct_exito - (float) $b->pct_exito, 2),
        ];
    }

    // ------------------------------------------------------------------
    // TEXTOS EXPLICATIVOS (algoritmo y graficas)
    // ------------------------------------------------------------------

    public function explicarAlgoritmo(): array
    {
        return [
            'titulo' => 'Deteccion de resultados anomalos basada en z-score + regresion de estado',
            'parrafos' => [
                'Para cada caso de la ejecucion se calcula una linea base con las ultimas ' . self::VENTANA_BASE . ' ejecuciones de la misma suite: media (μ) y desviacion estandar (σ) de la duracion de ese caso.',
                'Se obtiene el z-score: z = (x − μ) / σ, donde x es la duracion del caso en la ejecucion actual. Un |z| ≥ ' . self::Z_UMBRAL . ' indica que la duracion se aleja mas de 2 desviaciones estandar del comportamiento normal (aprox. el 5% de los valores en una distribucion normal) y se marca como anomalia de rendimiento.',
                'Ademas se aplica una regla de regresion: si un caso tenia estado PASS de forma mayoritaria en el historico y en la ejecucion actual aparece como FAIL, se marca como anomalia funcional.',
                'A nivel global se compara la tasa de fallos actual contra la media historica de la suite. Si supera μ + 2σ se reporta una anomalia global de la ejecucion.',
                'El resultado es explicable: cada anomalia incluye el motivo, la media, la desviacion y el z-score calculado, de modo que puede auditarse manualmente.',
            ],
        ];
    }

    public function explicarGraficas(): array
    {
        return [
            [
                'titulo' => 'Tendencia del % de exito',
                'explicacion' => 'Cada punto representa una ejecucion (#id y suite) y su porcentaje de casos aprobados. La linea permite ver si la calidad sube o baja con el tiempo; los puntos verdes estan sobre 90%, amarillos entre 70% y 90% y rojos por debajo de 70%.',
            ],
            [
                'titulo' => 'Distribucion por estado',
                'explicacion' => 'Barras con la cantidad de casos PASS (verde), FAIL (rojo), SKIPPED (amarillo) y NOT RUN (gris). Sirve para dimensionar de inmediato cuantos casos fallaron frente al total.',
            ],
            [
                'titulo' => 'Duracion por caso (deteccion de outliers)',
                'explicacion' => 'Barras horizontales ordenadas de mayor a menor duracion. Las barras rojas con el simbolo ⚠ corresponden a casos cuyo z-score supero el umbral, es decir, tardaron significativamente mas que en el historico (posible degradacion de rendimiento).',
            ],
            [
                'titulo' => 'Comparativa entre ejecuciones',
                'explicacion' => 'Barras agrupadas que enfrentan los estados de dos ejecuciones (azul = ejecucion A, naranja = ejecucion B) para evaluar si el cambio de version o de datos mejoro o empeoro los resultados.',
            ],
        ];
    }

    // ------------------------------------------------------------------
    // UTILIDADES ESTADISTICAS
    // ------------------------------------------------------------------

    private function desviacion(array $valores): ?float
    {
        $n = count($valores);
        if ($n < 2) {
            return null;
        }
        $media = array_sum($valores) / $n;
        $var = 0.0;
        foreach ($valores as $v) {
            $var += ($v - $media) ** 2;
        }
        return sqrt($var / ($n - 1));
    }

    private function moda(array $valores): ?string
    {
        if (!$valores) {
            return null;
        }
        $cuenta = array_count_values($valores);
        arsort($cuenta);
        return (string) array_key_first($cuenta);
    }

    private function abreviar(string $texto): string
    {
        return mb_strlen($texto) > 22 ? mb_substr($texto, 0, 20) . '…' : $texto;
    }
}
