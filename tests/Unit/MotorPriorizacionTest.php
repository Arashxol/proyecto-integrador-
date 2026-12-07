<?php

namespace Tests\Unit;

use App\Services\Priorizacion\MotorPriorizacion;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class MotorPriorizacionTest extends TestCase
{
    private function entrada(array $cambios = []): array
    {
        return array_replace([
            'candidata' => true, 'identificacion' => 'confirmada', 'aptitud' => 'apta',
            'urgencia' => 'ordinaria', 'recoleccion' => '2026-10-06 09:00:00',
            'recepcion' => '2026-10-06 09:10:00', 'entrega' => '2026-10-06 10:10:00',
            'protocolo_clave' => '1|Sangre',
        ], $cambios);
    }

    private function evaluar(array $entrada, array $config = [], string $momento = '2026-10-06 10:00:00'): array
    {
        return (new MotorPriorizacion)->evaluar($this->entrada($entrada), $config, CarbonImmutable::parse($momento, 'UTC'));
    }

    public function test_rutinaria_y_urgente_solo_si_hay_autorizacion_y_aptitud(): void
    {
        $this->assertSame('rutinaria', $this->evaluar([])['calculada']);
        $this->assertSame('rutinaria', $this->evaluar(['urgencia' => 'autorizada'])['calculada']);
        $urgente = ['urgencia' => 'autorizada', 'urgencia_autorizada_por' => 7];
        $this->assertSame('urgente', $this->evaluar($urgente)['calculada']);
        $this->assertSame('revision', $this->evaluar($urgente + ['aptitud' => 'no_apta'])['estado']);
    }

    public function test_identificacion_inconsistente_y_datos_obligatorios_faltantes_se_revisan(): void
    {
        $inconsistente = $this->evaluar(['identificacion' => 'inconsistente', 'urgencia' => 'autorizada', 'urgencia_autorizada_por' => 7]);
        $this->assertSame('revision', $inconsistente['estado']);
        $this->assertNull($inconsistente['calculada']);
        $this->assertContains('ID-01', array_column($inconsistente['activadas'], 'codigo'));

        $sinRecepcion = $this->evaluar(['recepcion' => null, 'aptitud' => null]);
        $this->assertSame(['recepcion', 'aptitud'], $sinRecepcion['faltantes']);
        $this->assertSame('revision', $sinRecepcion['estado']);

        $sinUrgencia = $this->evaluar(['urgencia' => null, 'entrega' => null]);
        $this->assertSame('procesable', $sinUrgencia['estado']);
        $this->assertArrayHasKey('URG-01', $sinUrgencia['sin_datos']);
        $this->assertNotContains('PLA-01', array_column($sinUrgencia['activadas'], 'codigo'));

        $fuera = $this->evaluar(['candidata' => false]);
        $this->assertSame('fuera', $fuera['estado']);
        $this->assertSame(['COL-01'], array_column($fuera['activadas'], 'codigo'));
    }

    public function test_conservacion_vencida_y_precedencia_con_parametros_ficticios(): void
    {
        $config = [
            'activas' => ['CON-01' => true, 'CON-02' => true, 'PLA-01' => true, 'ESP-01' => true],
            'protocolos' => ['1|Sangre' => ['base' => 'recoleccion', 'limite' => 65, 'aviso' => 10, 'prioridad' => 'preferente', 'version' => 3, 'fuente' => 'Prueba ficticia']],
            'aviso_entrega' => 15, 'espera_maxima' => 45, 'prioridad_espera' => 'preferente',
        ];

        $normal = $this->evaluar([], $config);
        $this->assertSame('preferente', $normal['calculada']);
        $this->assertSame(['CON-02', 'PLA-01', 'ESP-01', 'BASE-01', 'ORD-01'], array_column($normal['activadas'], 'codigo'));
        $this->assertSame(5.0, $normal['activadas'][0]['evidencias'][0]['valor']);
        $this->assertSame($normal, $this->evaluar([], $config));

        $urgente = $this->evaluar(['urgencia' => 'autorizada', 'urgencia_autorizada_por' => 7], $config);
        $this->assertSame('urgente', $urgente['calculada']);
        $this->assertSame('URG-01', $urgente['activadas'][0]['codigo']);
        $this->assertContains('CON-02', array_column($urgente['activadas'], 'codigo'));

        $vencida = $this->evaluar(['urgencia' => 'autorizada', 'urgencia_autorizada_por' => 7], $config, '2026-10-06 10:05:00');
        $this->assertSame('revision', $vencida['estado']);
        $this->assertNull($vencida['calculada']);
        $this->assertSame(['CON-01'], array_column($vencida['activadas'], 'codigo'));

        $sinProtocolo = $this->evaluar(['protocolo_clave' => '2|Orina'], $config);
        $this->assertArrayHasKey('CON-01', $sinProtocolo['sin_datos']);
        $this->assertNull($sinProtocolo['protocolo']);
    }

    public function test_espera_eleva_prioridad_al_alcanzar_el_umbral(): void
    {
        $config = ['activas' => ['ESP-01' => true], 'espera_maxima' => 50, 'prioridad_espera' => 'preferente'];
        $this->assertSame('rutinaria', $this->evaluar([], $config, '2026-10-06 09:59:00')['calculada']);
        $this->assertSame('preferente', $this->evaluar([], $config)['calculada']);
    }
}
