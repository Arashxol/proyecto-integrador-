<?php

namespace Qa;

/**
 * Generador de graficas SVG para el modulo de deteccion de resultados anomalos.
 * No requiere librerias externas: devuelve cadenas SVG listas para insertar en Blade.
 */
class GraficasQA
{
    public static function colorEstado(string $estado): string
    {
        return match (strtoupper($estado)) {
            'PASS'    => '#22c55e',
            'FAIL'    => '#ef4444',
            'SKIPPED' => '#eab308',
            default   => '#94a3b8',
        };
    }

    /**
     * Grafico de linea: evolucion del % de exito entre ejecuciones.
     * @param array $puntos [['label'=>'Ejec #3','valor'=>100.0], ...]
     */
    public static function tendencia(array $puntos, int $ancho = 760, int $alto = 260): string
    {
        if (count($puntos) === 0) {
            return self::vacio('Sin ejecuciones registradas');
        }

        $izq = 46; $der = 18; $sup = 18; $inf = 42;
        $w = $ancho - $izq - $der;
        $h = $alto - $sup - $inf;
        $n = max(count($puntos) - 1, 1);

        $svg  = '<svg viewBox="0 0 ' . $ancho . ' ' . $alto . '" width="100%" style="max-width:' . $ancho . 'px" role="img">';
        $svg .= '<rect x="0" y="0" width="' . $ancho . '" height="' . $alto . '" fill="#ffffff" rx="10"/>';

        // rejilla horizontal
        foreach ([0, 25, 50, 75, 100] as $pct) {
            $y = $sup + $h - ($pct / 100) * $h;
            $svg .= '<line x1="' . $izq . '" y1="' . $y . '" x2="' . ($izq + $w) . '" y2="' . $y . '" stroke="#e2e8f0" stroke-width="1"/>';
            $svg .= '<text x="' . ($izq - 8) . '" y="' . ($y + 4) . '" font-size="10" fill="#64748b" text-anchor="end">' . $pct . '%</text>';
        }

        $pts = [];
        foreach ($puntos as $i => $p) {
            $x = $izq + ($n === 0 ? 0 : ($i / $n) * $w);
            $y = $sup + $h - (max(0, min(100, (float) $p['valor'])) / 100) * $h;
            $pts[] = [$x, $y, $p['label'], (float) $p['valor']];
        }

        $poly = implode(' ', array_map(fn ($p) => $p[0] . ',' . $p[1], $pts));
        $svg .= '<polyline points="' . $poly . '" fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linejoin="round"/>';

        foreach ($pts as $p) {
            $color = $p[3] >= 90 ? '#22c55e' : ($p[3] >= 70 ? '#eab308' : '#ef4444');
            $svg .= '<circle cx="' . $p[0] . '" cy="' . $p[1] . '" r="5" fill="' . $color . '" stroke="#fff" stroke-width="1.5"/>';
            $svg .= '<text x="' . $p[0] . '" y="' . ($alto - 14) . '" font-size="9" fill="#64748b" text-anchor="middle">' . e($p[2]) . '</text>';
        }

        $svg .= '</svg>';
        return $svg;
    }

    /**
     * Grafico de barras verticales por estado.
     * @param array $conteos ['PASS'=>10,'FAIL'=>2,'SKIPPED'=>0,'NOT RUN'=>0]
     */
    public static function barrasEstados(array $conteos, int $ancho = 460, int $alto = 230): string
    {
        $max = max(1, ...array_values($conteos));
        $izq = 34; $sup = 16; $inf = 34;
        $w = $ancho - $izq - 16;
        $h = $alto - $sup - $inf;
        $n = max(1, count($conteos));
        $bw = min(70, ($w / $n) - 18);

        $svg  = '<svg viewBox="0 0 ' . $ancho . ' ' . $alto . '" width="100%" style="max-width:' . $ancho . 'px" role="img">';
        $svg .= '<rect x="0" y="0" width="' . $ancho . '" height="' . $alto . '" fill="#ffffff" rx="10"/>';
        $i = 0;
        foreach ($conteos as $estado => $valor) {
            $v = (int) $valor;
            $bh = ($v / $max) * $h;
            $x = $izq + ($i / $n) * $w + (($w / $n) - $bw) / 2;
            $y = $sup + $h - $bh;
            $svg .= '<rect x="' . $x . '" y="' . $y . '" width="' . $bw . '" height="' . max($bh, 1) . '" fill="' . self::colorEstado($estado) . '" rx="4"/>';
            $svg .= '<text x="' . ($x + $bw / 2) . '" y="' . ($y - 5) . '" font-size="11" font-weight="600" fill="#334155" text-anchor="middle">' . $v . '</text>';
            $svg .= '<text x="' . ($x + $bw / 2) . '" y="' . ($alto - 12) . '" font-size="10" fill="#475569" text-anchor="middle">' . e($estado) . '</text>';
            $i++;
        }
        $svg .= '</svg>';
        return $svg;
    }

    /**
     * Barras horizontales de duracion por caso, marcando anomalias en rojo.
     * @param array $casos [['label'=>'F-SMK-001','ms'=>120,'anomalia'=>false], ...]
     */
    public static function duraciones(array $casos, int $ancho = 640, int $fila = 26): string
    {
        if (count($casos) === 0) {
            return self::vacio('Sin resultados de casos');
        }
        $alto = 26 + count($casos) * $fila + 16;
        $izq = 150; $der = 70;
        $w = $ancho - $izq - $der;
        $max = max(1, ...array_map(fn ($c) => (int) $c['ms'], $casos));

        $svg  = '<svg viewBox="0 0 ' . $ancho . ' ' . $alto . '" width="100%" style="max-width:' . $ancho . 'px" role="img">';
        $svg .= '<rect x="0" y="0" width="' . $ancho . '" height="' . $alto . '" fill="#ffffff" rx="10"/>';
        $y = 15;
        foreach ($casos as $c) {
            $ms = (int) $c['ms'];
            $bw = max(2, ($ms / $max) * $w);
            $color = !empty($c['anomalia']) ? '#ef4444' : '#3b82f6';
            $svg .= '<text x="' . ($izq - 10) . '" y="' . ($y + 14) . '" font-size="10" fill="#334155" text-anchor="end">' . e($c['label']) . '</text>';
            $svg .= '<rect x="' . $izq . '" y="' . $y . '" width="' . $bw . '" height="18" fill="' . $color . '" rx="3"/>';
            $svg .= '<text x="' . ($izq + $bw + 6) . '" y="' . ($y + 14) . '" font-size="10" fill="#475569">' . $ms . ' ms' . (!empty($c['anomalia']) ? ' ⚠' : '') . '</text>';
            $y += $fila;
        }
        $svg .= '</svg>';
        return $svg;
    }

    /**
     * Barras agrupadas para comparar dos ejecuciones.
     */
    public static function comparativa(array $a, array $b, string $la, string $lb, int $ancho = 620, int $alto = 280): string
    {
        $estados = ['PASS', 'FAIL', 'SKIPPED', 'NOT RUN'];
        $max = max(1, ...array_values($a), ...array_values($b));
        $izq = 34; $sup = 16; $inf = 40;
        $w = $ancho - $izq - 16;
        $h = $alto - $sup - $inf;
        $grupo = $w / count($estados);
        $bw = min(34, $grupo / 3);

        $svg  = '<svg viewBox="0 0 ' . $ancho . ' ' . $alto . '" width="100%" style="max-width:' . $ancho . 'px" role="img">';
        $svg .= '<rect x="0" y="0" width="' . $ancho . '" height="' . $alto . '" fill="#ffffff" rx="10"/>';
        $svg .= '<rect x="' . $izq . '" y="4" width="10" height="10" fill="#2563eb"/><text x="' . ($izq + 15) . '" y="13" font-size="10" fill="#334155">' . e($la) . '</text>';
        $svg .= '<rect x="' . ($izq + 150) . '" y="4" width="10" height="10" fill="#f97316"/><text x="' . ($izq + 165) . '" y="13" font-size="10" fill="#334155">' . e($lb) . '</text>';

        foreach ($estados as $i => $estado) {
            $gx = $izq + $i * $grupo;
            $va = (int) ($a[$estado] ?? 0);
            $vb = (int) ($b[$estado] ?? 0);
            $ha = ($va / $max) * ($h - 20);
            $hb = ($vb / $max) * ($h - 20);
            $base = $sup + $h;
            $svg .= '<rect x="' . ($gx + $grupo / 2 - $bw - 2) . '" y="' . ($base - $ha) . '" width="' . $bw . '" height="' . max($ha, 1) . '" fill="#2563eb" rx="3"/>';
            $svg .= '<rect x="' . ($gx + $grupo / 2 + 2) . '" y="' . ($base - $hb) . '" width="' . $bw . '" height="' . max($hb, 1) . '" fill="#f97316" rx="3"/>';
            $svg .= '<text x="' . ($gx + $grupo / 2) . '" y="' . ($alto - 12) . '" font-size="10" fill="#475569" text-anchor="middle">' . e($estado) . '</text>';
        }
        $svg .= '</svg>';
        return $svg;
    }

    public static function vacio(string $mensaje): string
    {
        return '<div style="padding:22px;border:1px dashed #cbd5e1;border-radius:10px;color:#64748b;font-size:.9rem">' . e($mensaje) . '</div>';
    }
}
