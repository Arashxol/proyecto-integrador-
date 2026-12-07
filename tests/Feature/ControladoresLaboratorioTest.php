<?php

namespace Tests\Feature;

use App\Models\Muestra;
use App\Models\OrdenAnalisis;
use App\Models\Paciente;
use App\Models\TipoAnalisis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControladoresLaboratorioTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarda_y_valida_cero_en_una_muestra_sin_resultado_previo(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'Bioquimico']));
        $muestra = $this->crearMuestra('CERO');

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('ordenes.pendientes'))->assertOk()->assertSee('requiere captura individual');
        $this->post(route('laboratorio.guardar_resultado', $muestra), ['resultado' => '0'])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('muestras_revision', [$muestra->id => $muestra->codigo_muestra]);

        $this->assertSame('0', $muestra->resultado()->firstOrFail()->resultado);
        $this->assertSame('Resultado Listo', $muestra->fresh()->estado);
        $this->assertSame('Completada', $muestra->orden()->firstOrFail()->estado);
        $this->get(route('muestras.show', $muestra))->assertOk()->assertSee('Validado');
    }

    public function test_guardado_por_orden_rechaza_datos_invalidos_y_revierte_un_lote_incompleto(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'Bioquimico']));
        $muestra = $this->crearMuestra('PRINCIPAL');
        $otra = $this->crearMuestra('OTRA');
        $resultado = $muestra->resultado()->create(['resultado' => 'Pendiente']);
        $ajeno = $otra->resultado()->create(['resultado' => 'Pendiente']);
        $ruta = route('laboratorio.guardar_resultados', $muestra->orden_id);

        $this->get(route('ordenes.pendientes'))->assertOk()->assertSee('alerta-resultado.js');
        $this->post($ruta, ['resultados' => [$resultado->id => ['valor' => []]]])
            ->assertSessionHasErrors("resultados.{$resultado->id}.valor");

        $this->post($ruta, [
            'resultados' => [$resultado->id => ['valor' => '90 mg/dL'], $ajeno->id => ['valor' => '100 mg/dL']],
        ])->assertNotFound();

        $this->assertSame('Pendiente', $resultado->fresh()->resultado);
        $this->assertSame('Recolectado', $muestra->fresh()->estado);
        $this->assertSame('Pendiente', $ajeno->fresh()->resultado);

        $this->post($ruta, ['resultados' => [$resultado->id => ['valor' => '90 mg/dL']]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('resultados.index'))->assertOk()->assertSeeText('90 mg/dL');
    }

    public function test_recepcion_puede_consultar_el_reporte(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'Recepcionista']));
        $muestra = $this->crearMuestra('REPORTE');
        $muestra->orden()->update(['estado' => 'Completada', 'total' => 120]);

        $this->get(route('laboratorio.reportes'))
            ->assertOk()->assertViewHas('ingresosPorMes', fn ($meses) => $meses->count() === 1
                && (float) $meses->first()->ingresos === 120.0);
    }

    public function test_ambos_registros_generan_codigos_cortos_y_conservan_los_existentes(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'Recepcionista']));
        $anterior = $this->crearMuestra('ANTERIOR');
        $examenOrina = TipoAnalisis::create(['nombre' => 'Examen de orina', 'categoria' => 'Prueba', 'precio' => 60]);
        $datos = [
            'nombre_completo' => 'Paciente de prueba', 'edad' => 30, 'sexo' => 'Femenino',
        ];

        $this->post(route('pacientes.guardar'), $datos + [
            'ci' => '1234567', 'examenes' => [$anterior->tipo_analisis_id, $examenOrina->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('laboratorio.registrar'), $datos + [
            'ci' => '1234568', 'examenes' => [$anterior->tipo_analisis_id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $nuevas = Muestra::where('id', '>', $anterior->id)->with('resultado')->orderBy('id')->get();
        $this->assertSame(['M-0002', 'M-0003', 'M-0004'], $nuevas->pluck('codigo_muestra')->all());
        $this->assertSame(['Sangre', 'Orina', 'Sangre'], $nuevas->pluck('tipo_muestra')->all());
        $this->assertSame(['Pendiente', 'Pendiente', 'Pendiente'], $nuevas->pluck('resultado.estado')->all());
        $this->assertSame('MUE-ANTERIOR', $anterior->fresh()->codigo_muestra);
        $this->get(route('muestras.index', ['buscar' => 'M-0003']))->assertOk()->assertSeeText('M-0003');
    }

    private function crearMuestra(string $codigo): Muestra
    {
        $paciente = Paciente::create([
            'nombre_completo' => 'Paciente de prueba',
            'ci' => $codigo,
            'edad' => 30,
            'sexo' => 'Femenino',
            'fecha_registro' => today()->toDateString(),
        ]);
        $orden = OrdenAnalisis::create([
            'codigo_orden' => $codigo,
            'paciente_id' => $paciente->id,
            'fecha_solicitud' => today()->toDateString(),
            'fecha_entrega_estimada' => today()->toDateString(),
        ]);
        $tipo = TipoAnalisis::create([
            'nombre' => 'Examen '.$codigo,
            'categoria' => 'Prueba',
            'precio' => 120,
            'valores_referencia' => '70 - 100 mg/dL',
        ]);

        return Muestra::create([
            'codigo_muestra' => 'MUE-'.$codigo,
            'orden_id' => $orden->id,
            'tipo_analisis_id' => $tipo->id,
            'tipo_muestra' => 'Sangre',
            'fecha_recoleccion' => now(),
        ]);
    }
}
