<?php

namespace App\Services\Priorizacion;

use Carbon\CarbonImmutable;
use LogicException;

class MotorPriorizacion
{
    public const NIVELES = ['urgente' => 1, 'preferente' => 2, 'rutinaria' => 3];

    public const TIPOS = ['Sangre', 'Orina', 'Heces', 'Saliva', 'Tejido', 'Otro'];

    public const REGLAS_CONFIGURABLES = ['CON-01', 'CON-02', 'PLA-01', 'ESP-01'];

    public function catalogo(array $parametros): array
    {
        $definiciones = [
            ['COL-01', 'Fuera de la cola', 'La muestra u orden ya no está pendiente de procesamiento.',
                'DIALAB · estados de muestra, resultado y orden', 'integridad', 10, [['candidata', 'igual', false]], ['estado' => 'fuera']],
            ['ID-01', 'Identificación inconsistente', 'Una discrepancia explícita exige revisar la identificación.',
                'Requisito de trazabilidad de DIALAB', 'integridad', 20, [['identificacion', 'igual', 'inconsistente']], ['estado' => 'revision']],
            ['DAT-01', 'Datos de ingreso incompletos', 'Falta un dato obligatorio para decidir la aptitud operativa.',
                'Requisitos de ingreso de este módulo', 'integridad', 30, [['faltan_obligatorios', 'igual', true]], ['estado' => 'revision']],
            ['DAT-02', 'Cronología inconsistente', 'Las fechas registradas no permiten establecer la recepción.',
                'Integridad cronológica de DIALAB', 'integridad', 40, [['cronologia_invalida', 'igual', true]], ['estado' => 'revision']],
            ['APT-01', 'Aptitud desfavorable', 'El personal autorizado registró una aptitud desfavorable.',
                'Registro de aptitud por Bioquímico o Administrador', 'aptitud', 10, [['aptitud', 'igual', 'no_apta']], ['estado' => 'revision']],
            ['CON-01', 'Conservación vencida', 'El límite registrado se alcanzó o se superó.',
                'Protocolo aprobado para el examen y tipo de muestra', 'aptitud', 20, [['minutos_conservacion', 'menor_igual', 0]], ['estado' => 'revision']],
            ['URG-01', 'Urgencia autorizada', 'La urgencia está autorizada y la muestra es apta para la cola.',
                'Registro de urgencia por Bioquímico o Administrador', 'prioridad', 10, [['urgencia_autorizada', 'igual', true]], ['prioridad' => 'urgente']],
            ['CON-02', 'Conservación próxima', 'El tiempo restante se encuentra en la ventana de aviso aprobada.',
                'Protocolo aprobado para el examen y tipo de muestra', 'prioridad', 20,
                [['minutos_conservacion', 'mayor', 0], ['minutos_conservacion', 'menor_igual', '@aviso_conservacion']],
                ['prioridad' => '@prioridad_conservacion']],
            ['PLA-01', 'Plazo de entrega próximo', 'La entrega está dentro de la ventana operativa o ya venció.',
                $parametros['fuente_plazo'] ?? 'Criterio operativo pendiente de aprobación', 'prioridad', 30,
                [['minutos_entrega', 'menor_igual', '@aviso_entrega']], ['prioridad' => 'preferente']],
            ['ESP-01', 'Espera excesiva', 'La espera desde recepción alcanzó el umbral aprobado.',
                $parametros['fuente_espera'] ?? 'Criterio operativo pendiente de aprobación', 'prioridad', 40,
                [['minutos_espera', 'mayor_igual', '@espera_maxima']], ['prioridad' => '@prioridad_espera']],
            ['BASE-01', 'Prioridad rutinaria', 'Muestra apta sin una regla de mayor precedencia.',
                'Orden base de la cola de DIALAB', 'prioridad', 99, [], ['prioridad' => 'rutinaria']],
            ['ORD-01', 'Desempate', 'Ante igual prioridad se aplica el criterio de orden configurado.',
                'Política operativa de DIALAB', 'orden', 10, [], ['desempate' => $parametros['desempate'] ?? 'recepcion']],
        ];

        $reglas = [];
        foreach ($definiciones as [$codigo, $nombre, $descripcion, $fuente, $fase, $precedencia, $condiciones, $accion]) {
            $cambio = $parametros['metadatos'][$codigo] ?? [];
            $reglas[$codigo] = compact('codigo', 'nombre', 'descripcion', 'fuente', 'fase', 'precedencia', 'condiciones', 'accion') + [
                'activa' => !in_array($codigo, self::REGLAS_CONFIGURABLES, true) || ($parametros['activas'][$codigo] ?? false),
                'version' => $cambio['version'] ?? 1,
                'usuario_id' => $cambio['usuario_id'] ?? null,
                'fecha' => $cambio['fecha'] ?? ($parametros['creado_en'] ?? null),
            ];
        }

        return $reglas;
    }

    public function evaluar(array $entrada, array $parametros, CarbonImmutable $ahora): array
    {
        $reglas = $this->catalogo($parametros);
        $fases = ['integridad' => 1, 'aptitud' => 2, 'prioridad' => 3, 'orden' => 4];
        uasort($reglas, fn ($a, $b) => [$fases[$a['fase']], $a['precedencia'], $a['codigo']]
            <=> [$fases[$b['fase']], $b['precedencia'], $b['codigo']]);
        $protocolo = $parametros['protocolos'][$entrada['protocolo_clave'] ?? ''] ?? null;
        $faltantes = [];
        foreach (['recoleccion', 'recepcion', 'identificacion', 'aptitud'] as $campo) {
            if (!isset($entrada[$campo])) {
                $faltantes[] = $campo;
            }
        }

        $recoleccion = $this->fecha($entrada['recoleccion'] ?? null, $ahora);
        $recepcion = $this->fecha($entrada['recepcion'] ?? null, $ahora);
        $entrega = $this->fecha($entrada['entrega'] ?? null, $ahora);
        $baseConservacion = ($protocolo['base'] ?? null) === 'recepcion' ? $recepcion : $recoleccion;
        $finConservacion = $baseConservacion && isset($protocolo['limite'])
            ? $baseConservacion->addMinutes($protocolo['limite'])
            : null;
        $cronologiaInvalida = ($recoleccion && $recoleccion->gt($ahora)) || ($recepcion && $recepcion->gt($ahora))
            || ($recoleccion && $recepcion && $recepcion->lt($recoleccion));

        $hechos = array_replace($entrada, [
            'faltan_obligatorios' => $faltantes !== [],
            'cronologia_invalida' => $cronologiaInvalida ? true : ($recoleccion && $recepcion ? false : null),
            'urgencia_autorizada' => match ($entrada['urgencia'] ?? null) {
                'ordinaria' => false,
                'autorizada' => isset($entrada['urgencia_autorizada_por']) ? true : null,
                default => null,
            },
            'minutos_conservacion' => $finConservacion ? $ahora->diffInMinutes($finConservacion, false) : null,
            'minutos_entrega' => $entrega ? $ahora->diffInMinutes($entrega, false) : null,
            'minutos_espera' => $recepcion ? $recepcion->diffInMinutes($ahora, false) : null,
            'aviso_conservacion' => $protocolo['aviso'] ?? null,
            'prioridad_conservacion' => $protocolo['prioridad'] ?? null,
            'aviso_entrega' => $parametros['aviso_entrega'] ?? null,
            'espera_maxima' => $parametros['espera_maxima'] ?? null,
            'prioridad_espera' => $parametros['prioridad_espera'] ?? null,
        ]);

        if ($protocolo && $finConservacion) {
            $hechos['limite_conservacion'] = $finConservacion->toDateTimeString();
            $hechos['base_conservacion'] = $protocolo['base'];
        }

        $estado = 'procesable';
        $calculada = null;
        $activadas = [];
        $sinDatos = [];
        $fasePrevia = null;

        foreach ($reglas as $regla) {
            $fase = $regla['fase'];
            if (!$regla['activa'] || ($fase === 'orden' && $estado !== 'procesable')) {
                continue;
            }
            if ($fase !== $fasePrevia) {
                $fasePrevia = $fase;
                $hechos['apta_para_priorizar'] = $estado === 'procesable';
            }
            if (($estado === 'fuera' && $regla['codigo'] !== 'COL-01')
                || ($fase === 'prioridad' && !$hechos['apta_para_priorizar'])) {
                continue;
            }

            [$coincide, $evidencias, $desconocidos] = $this->condiciones($regla['condiciones'], $hechos);
            if ($desconocidos !== []) {
                $sinDatos[$regla['codigo']] = $desconocidos;
            }
            if (!$coincide) {
                continue;
            }

            $accion = array_map(fn ($valor) => $this->resolver($valor, $hechos), $regla['accion']);
            $estado = $accion['estado'] ?? $estado;
            // La primera conclusión de prioridad gana por precedencia. Las demás se conservan.
            $calculada ??= $accion['prioridad'] ?? null;
            $fuente = str_starts_with($regla['codigo'], 'CON-') ? ($protocolo['fuente'] ?? $regla['fuente']) : $regla['fuente'];
            $activadas[] = array_replace($regla, compact('accion', 'evidencias', 'fuente'), [
                'explicacion' => $this->explicacion($regla['codigo'], $hechos, $faltantes, $regla['descripcion']),
            ]);
        }

        return [
            'estado' => $estado,
            'calculada' => $calculada,
            'faltantes' => $faltantes,
            'sin_datos' => $sinDatos,
            'activadas' => $activadas,
            'versiones_reglas' => array_column($reglas, 'version', 'codigo'),
            'protocolo' => $protocolo,
            'desempate' => $parametros['desempate'] ?? 'recepcion',
            'espera_minutos' => $hechos['minutos_espera'],
        ];
    }

    private function fecha(?string $valor, CarbonImmutable $ahora): ?CarbonImmutable
    {
        return $valor === null ? null : CarbonImmutable::parse($valor, $ahora->getTimezone());
    }

    private function resolver(mixed $valor, array $hechos): mixed
    {
        return is_string($valor) && str_starts_with($valor, '@')
            ? ($hechos[substr($valor, 1)] ?? null)
            : $valor;
    }

    private function condiciones(array $condiciones, array $hechos): array
    {
        $coincide = true;
        $evidencias = [];
        $desconocidos = [];
        foreach ($condiciones as [$campo, $operador, $objetivo]) {
            $valor = $hechos[$campo] ?? null;
            $umbral = $this->resolver($objetivo, $hechos);
            if ($valor === null || $umbral === null) {
                $desconocidos[] = $valor === null ? $campo : substr($objetivo, 1);
                $coincide = false;
                continue;
            }

            $cumple = match ($operador) {
                'igual' => $valor === $umbral,
                'mayor' => $valor > $umbral,
                'menor_igual' => $valor <= $umbral,
                'mayor_igual' => $valor >= $umbral,
                default => throw new LogicException('Operador de priorización no permitido.'),
            };
            $coincide = $coincide && $cumple;
            $evidencias[] = compact('campo', 'valor', 'operador', 'umbral');
        }

        return [$coincide, $evidencias, $desconocidos];
    }

    private function explicacion(string $codigo, array $h, array $faltantes, string $descripcion): string
    {
        $espera = round($h['minutos_espera'] ?? 0, 2);
        $entrega = round($h['minutos_entrega'] ?? 0, 2);
        $conservacion = round($h['minutos_conservacion'] ?? 0, 2);
        return match ($codigo) {
            'DAT-01' => 'Faltan datos obligatorios: '.implode(', ', $faltantes).'.',
            'DAT-02' => "Fechas incompatibles. Recolección: {$h['recoleccion']}. Recepción: {$h['recepcion']}.",
            'CON-01' => "Límite de conservación: {$h['limite_conservacion']}. Restan {$conservacion} minutos, umbral: 0.",
            'CON-02' => "Restan {$conservacion} minutos de conservación. Ventana aprobada: {$h['aviso_conservacion']} minutos.",
            'PLA-01' => "Restan {$entrega} minutos para el corte de entrega ({$h['entrega']}). Ventana: {$h['aviso_entrega']} minutos.",
            'ESP-01' => "Espera desde recepción: {$espera} minutos. Umbral: {$h['espera_maxima']} minutos.",
            'URG-01' => "Urgencia autorizada por el usuario #{$h['urgencia_autorizada_por']}. Aptitud registrada: apta.",
            default => $descripcion,
        };
    }
}
