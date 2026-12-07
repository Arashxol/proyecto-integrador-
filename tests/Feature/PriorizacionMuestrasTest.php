<?php

namespace Tests\Feature;

use App\Models\Muestra;
use App\Models\OrdenAnalisis;
use App\Models\Paciente;
use App\Models\TipoAnalisis;
use App\Models\User;
use App\Services\Priorizacion\ColaPriorizacion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriorizacionMuestrasTest extends TestCase
{
    use RefreshDatabase;

    private User $bioquimico;

    protected function setUp(): void
    {
        parent::setUp();
        config(['priorizacion.zona_horaria' => config('app.timezone')]);
        $this->travelTo(CarbonImmutable::parse('2026-10-06 10:00:00', config('app.timezone')));
        $this->bioquimico = User::factory()->create(['rol' => 'Bioquimico']);
        $this->actingAs($this->bioquimico);
    }

    public function test_desempate_posicion_global_y_exclusion_de_muestras_no_pendientes(): void
    {
        $tardia = $this->muestra('TARDIA', '09:40');
        $temprana = $this->muestra('TEMPRANA', '09:10');
        $rechazada = $this->muestra('RECHAZADA', '09:05');
        $rechazada->resultado()->create(['resultado' => 'Prueba', 'estado' => 'Rechazado']);
        $lista = $this->muestra('FINALIZADA', '09:20');
        $lista->update(['estado' => 'Resultado Listo']);
        $cancelada = $this->muestra('CANCELADA', '09:15');
        $cancelada->orden()->firstOrFail()->update(['estado' => 'Cancelada']);
        $revision = $this->muestra('REVISION');
        $this->assertSame('fuera', $rechazada->evaluacionPrioridad()->firstOrFail()->estado);
        $this->assertSame('fuera', $cancelada->evaluacionPrioridad()->firstOrFail()->estado);

        $this->get(route('priorizacion.index'))->assertOk()
            ->assertSeeInOrder(['MUE-TEMPRANA', 'MUE-TARDIA'])
            ->assertDontSee('MUE-FINALIZADA')->assertDontSee('MUE-RECHAZADA')
            ->assertDontSee('MUE-CANCELADA')->assertDontSee('MUE-REVISION');

        $this->get(route('priorizacion.index', ['buscar' => 'MUE-TARDIA']))->assertOk()
            ->assertViewHas('muestras', fn ($lista) => (int) $lista->first()->posicion === 2);
        $this->get(route('priorizacion.index', ['vista' => 'revision']))->assertOk()->assertSee('MUE-REVISION');
        $this->get(route('priorizacion.show', $temprana))->assertOk()->assertSee('Historial de evaluaciones');

        $tardia->orden()->firstOrFail()->update(['fecha_entrega_estimada' => '2026-10-06']);
        $this->actingAs(User::factory()->create(['rol' => 'Administrador']))
            ->post(route('priorizacion.parametros'), ['version' => 1, 'desempate' => 'entrega'])->assertSessionHasNoErrors();
        $this->artisan('priorizacion:reevaluar')->assertSuccessful();
        $this->get(route('priorizacion.index'))->assertOk()->assertSeeInOrder(['MUE-TARDIA', 'MUE-TEMPRANA']);
    }

    public function test_cambio_manual_caduca_no_salta_revision_y_queda_auditado(): void
    {
        $muestra = $this->muestra('MANUAL', '09:00');
        $ruta = route('priorizacion.manual', $muestra);
        $datos = [
            'accion' => 'asignar', 'prioridad' => 'urgente',
            'motivo' => 'Prueba de coordinación', 'vence_en' => '2026-10-06T10:05',
        ];
        $this->post($ruta, array_diff_key($datos, ['motivo' => true]))->assertSessionHasErrors('motivo');
        $this->post($ruta, $datos)->assertRedirect()->assertSessionHasNoErrors();
        $actual = $muestra->evaluacionPrioridad()->firstOrFail();
        $this->assertSame('rutinaria', $actual->calculada);
        $this->assertSame('urgente', $actual->efectiva);
        $this->assertDatabaseHas('priorizacion_cambios', [
            'muestra_id' => $muestra->id, 'anterior' => 'rutinaria', 'nueva' => 'urgente', 'usuario_id' => $this->bioquimico->id,
        ]);

        $this->travel(2)->minutes();
        $this->post(route('priorizacion.datos', $muestra), [
            'fecha_recepcion' => '2026-10-06T09:00', 'identificacion' => 'inconsistente', 'aptitud' => 'apta',
        ])->assertSessionHasNoErrors();
        $this->assertNull($muestra->evaluacionPrioridad()->firstOrFail()->efectiva);
        $this->post($ruta, $datos)->assertConflict();
        $this->get(route('priorizacion.index', ['vista' => 'revision']))->assertOk()->assertSee('MUE-MANUAL');

        $this->post(route('priorizacion.datos', $muestra), [
            'fecha_recepcion' => '2026-10-06T09:00', 'identificacion' => 'confirmada', 'aptitud' => 'apta',
        ])->assertSessionHasNoErrors();
        $this->assertSame('urgente', $muestra->evaluacionPrioridad()->firstOrFail()->efectiva);
        $this->travel(3)->minutes();
        $this->artisan('priorizacion:reevaluar')->assertSuccessful();
        $this->assertSame('rutinaria', $muestra->evaluacionPrioridad()->firstOrFail()->efectiva);
        $this->assertDatabaseCount('priorizacion_cambios', 1);
    }

    public function test_configuracion_sin_fuente_se_rechaza_y_reevaluacion_es_idempotente(): void
    {
        $muestra = $this->muestra('ESPERA', '09:10');
        $cola = app(ColaPriorizacion::class);
        $antes = $muestra->evaluacionesPrioridad()->count();
        $cola->evaluar($muestra->id, now()->toImmutable());
        $cola->evaluar($muestra->id, now()->toImmutable());
        $this->assertSame($antes, $muestra->evaluacionesPrioridad()->count());

        $this->actingAs(User::factory()->create(['rol' => 'Administrador']));
        $this->get(route('priorizacion.reglas'))->assertOk()->assertSee('Sin protocolos aprobados');
        $ruta = route('priorizacion.parametros');
        $parametros = [
            'version' => 1, 'desempate' => 'recepcion', 'activas' => ['ESP-01'],
            'espera_maxima' => 55, 'prioridad_espera' => 'preferente',
        ];
        $this->post($ruta, $parametros)->assertSessionHasErrors('espera_maxima');
        $this->post($ruta, $parametros + ['fuente_espera' => 'Política ficticia'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->get(route('priorizacion.index', ['vista' => 'revision']))
            ->assertOk()->assertSee('Evaluación desactualizada');
        $this->artisan('priorizacion:reevaluar')->assertSuccessful();
        $this->assertSame('rutinaria', $muestra->evaluacionPrioridad()->firstOrFail()->calculada);

        // Simula que pasó suficiente tiempo para una verificación periódica.
        $this->travel(15)->minutes();
        $this->artisan('priorizacion:reevaluar')->assertSuccessful();
        $this->assertSame('preferente', $muestra->evaluacionPrioridad()->firstOrFail()->calculada);
        $this->assertSame($antes + 2, $muestra->evaluacionesPrioridad()->count());

        $this->artisan('priorizacion:reevaluar')->assertSuccessful();
        $this->assertSame($antes + 2, $muestra->evaluacionesPrioridad()->count());
    }

    public function test_permisos_y_registro_de_urgencia_atribuible(): void
    {
        $muestra = $this->muestra('PERMISO');
        $datos = ['fecha_recepcion' => '2026-10-06T09:00', 'identificacion' => 'confirmada', 'aptitud' => 'apta', 'urgencia' => 'autorizada'];

        $this->get(route('priorizacion.reglas'))->assertForbidden();
        $this->post(route('priorizacion.datos', $muestra), $datos)->assertSessionHasErrors('urgencia_motivo');
        $this->post(route('priorizacion.datos', $muestra), $datos + ['urgencia_motivo' => 'Ejemplo operativo'])
            ->assertSessionHasNoErrors();
        $this->assertSame('urgente', $muestra->evaluacionPrioridad()->firstOrFail()->calculada);
        $this->assertSame($this->bioquimico->id, $muestra->fresh()->datos_priorizacion['urgencia_autorizada_por']);
        $this->get(route('priorizacion.show', $muestra))->assertOk()->assertSee('Urgencia autorizada');

        $this->actingAs(User::factory()->create(['rol' => 'Recepcionista']));
        $this->get(route('priorizacion.index'))->assertOk();
        $this->post(route('priorizacion.datos', $muestra), $datos)->assertForbidden();
        $this->post(route('priorizacion.manual', $muestra))->assertForbidden();
        $this->post(route('priorizacion.parametros'))->assertForbidden();

        $this->actingAs(User::factory()->create(['rol' => 'Paciente']));
        $this->get(route('priorizacion.index'))->assertForbidden();
        $this->get(route('priorizacion.show', $muestra))->assertForbidden();
    }

    public function test_recepcion_en_hora_de_bolivia_y_urgencia_por_formulario(): void
    {
        config(['priorizacion.zona_horaria' => 'America/La_Paz']);
        $muestra = $this->muestra('RECEPCION');
        $ruta = route('priorizacion.datos', $muestra);
        $datos = [
            'identificacion' => 'confirmada', 'aptitud' => 'apta', 'urgencia' => 'autorizada',
            'urgencia_motivo' => 'Ejemplo operativo autorizado',
        ];

        $this->get(route('priorizacion.show', $muestra))->assertOk()->assertSee('04:00:00');
        $this->post($ruta, $datos + ['fecha_recepcion' => '2026-10-06T03:59'])
            ->assertSessionHasErrors('fecha_recepcion');
        $this->post($ruta, $datos + ['fecha_recepcion' => '2026-10-06T06:01'])
            ->assertSessionHasErrors('fecha_recepcion');
        $this->post($ruta, $datos + ['fecha_recepcion' => '2026-10-06T05:02:30'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('09:02:30', $muestra->fresh()->fecha_recepcion->format('H:i:s'));
        $this->assertSame('urgente', $muestra->evaluacionPrioridad()->firstOrFail()->efectiva);
        $this->get(route('priorizacion.index', ['prioridad' => 'urgente']))
            ->assertOk()->assertSee('MUE-RECEPCION')->assertSee('05:02');
    }

    public function test_protocolo_ficticio_por_examen_se_versiona_y_bloquea_al_vencer(): void
    {
        $muestra = $this->muestra('PROTOCOLO', '09:00');
        $admin = User::factory()->create(['rol' => 'Administrador']);
        $this->actingAs($admin);

        $this->post(route('priorizacion.protocolo'), [
            'version' => 1, 'accion' => 'guardar', 'examen' => $muestra->tipo_analisis_id,
            'tipo' => 'Sangre', 'base' => 'recepcion', 'limite' => 70, 'aviso' => 15,
            'prioridad' => 'preferente', 'fuente' => 'Protocolo ficticio de pruebas',
        ])->assertSessionHasNoErrors();
        $this->get(route('priorizacion.reglas'))->assertOk()->assertSee('Protocolo ficticio de pruebas');

        $this->post(route('priorizacion.parametros'), [
            'version' => 2, 'desempate' => 'recepcion', 'activas' => ['CON-01', 'CON-02'],
        ])->assertSessionHasNoErrors();
        $this->artisan('priorizacion:reevaluar')->assertSuccessful();
        $actual = $muestra->evaluacionPrioridad()->firstOrFail();
        $this->assertSame('preferente', $actual->calculada);
        $this->assertSame(2, $actual->traza['protocolo']['version']);
        $this->assertSame($admin->id, $actual->traza['protocolo']['usuario_id']);

        $this->travel(15)->minutes();
        $this->artisan('priorizacion:reevaluar')->assertSuccessful();
        $actual = $muestra->evaluacionPrioridad()->firstOrFail();
        $this->assertSame('revision', $actual->estado);
        $this->assertSame('CON-01', $actual->traza['activadas'][0]['codigo']);
        $this->assertNull($actual->efectiva);
    }

    public function test_captura_directa_desde_procesamiento_y_revalida_la_elegibilidad_al_guardar(): void
    {
        $elegible = $this->muestra('CAPTURA', '09:00');
        $enRevision = $this->muestra('REVISION-CAPTURA');
        $cola = route('priorizacion.index');
        $captura = route('priorizacion.resultado', $elegible);
        $guardar = route('priorizacion.guardar_resultado', $elegible);

        $this->get($cola)->assertOk()->assertSee($captura)->assertSeeText('Registrar resultado');
        $this->get(route('priorizacion.index', ['vista' => 'revision']))
            ->assertOk()->assertDontSeeText('Registrar resultado');
        $this->get($captura)->assertOk()->assertSee($guardar)
            ->assertSeeText('Paciente ficticio')->assertSeeText('MUE-CAPTURA')->assertSee('alerta-resultado.js');

        $this->from($captura)->post($guardar, [
            'resultado' => [], 'interpretacion' => 'Registro de prueba',
        ])->assertRedirect($captura)->assertSessionHasErrors('resultado');
        $this->get($captura)->assertOk()->assertSeeText('Registro de prueba');

        $this->from($captura)->post($guardar, [
            'resultado' => '95 mg/dL', 'interpretacion' => 'Registro de prueba',
        ])->assertRedirect($cola)->assertSessionHasNoErrors();
        $this->assertSame('Resultado Listo', $elegible->fresh()->estado);
        $this->assertDatabaseHas('resultados', [
            'muestra_id' => $elegible->id, 'resultado' => '95 mg/dL', 'estado' => 'Validado',
            'bioquimico_validador_id' => $this->bioquimico->id, 'interpretacion' => 'Registro de prueba',
        ]);
        $this->get($cola)->assertOk()->assertSeeText('Resultado guardado y validado correctamente.')
            ->assertViewHas('muestras', fn ($muestras) => $muestras->isEmpty());

        $this->post($guardar, ['resultado' => '100 mg/dL'])->assertRedirect($cola)->assertSessionHasErrors('muestra');
        $this->assertSame('95 mg/dL', $elegible->resultado()->firstOrFail()->resultado);
        $this->get(route('priorizacion.resultado', $enRevision))->assertRedirect($cola)->assertSessionHasErrors('muestra');
        $this->post(route('priorizacion.guardar_resultado', $enRevision), ['resultado' => '100 mg/dL'])
            ->assertRedirect($cola)->assertSessionHasErrors('muestra');
        $this->assertFalse($enRevision->resultado()->exists());
    }

    public function test_recepcion_no_puede_abrir_ni_guardar_la_captura_desde_priorizacion(): void
    {
        $elegible = $this->muestra('SOLO-LABORATORIO', '09:00');
        $this->actingAs(User::factory()->create(['rol' => 'Recepcionista']));

        $this->get(route('priorizacion.index'))->assertOk()->assertDontSeeText('Registrar resultado');
        $this->get(route('priorizacion.resultado', $elegible))->assertForbidden();
        $this->post(route('priorizacion.guardar_resultado', $elegible), ['resultado' => '95 mg/dL'])->assertForbidden();
    }

    private function muestra(string $codigo, ?string $recepcion = null): Muestra
    {
        $paciente = Paciente::create([
            'nombre_completo' => 'Paciente ficticio', 'ci' => $codigo, 'edad' => 30,
            'sexo' => 'Femenino', 'fecha_registro' => '2026-10-06',
        ]);
        $orden = OrdenAnalisis::create([
            'codigo_orden' => $codigo, 'paciente_id' => $paciente->id,
            'fecha_solicitud' => '2026-10-06', 'fecha_entrega_estimada' => '2026-10-07',
        ]);
        $examen = TipoAnalisis::firstOrCreate(['nombre' => 'Examen ficticio'], ['precio' => 0, 'categoria' => 'Prueba']);

        $muestra = new Muestra([
            'codigo_muestra' => 'MUE-'.$codigo, 'orden_id' => $orden->id, 'tipo_analisis_id' => $examen->id,
            'tipo_muestra' => 'Sangre', 'fecha_recoleccion' => '2026-10-06 08:00:00',
        ]);
        if ($recepcion !== null) {
            $muestra->fecha_recepcion = "2026-10-06 {$recepcion}:00";
            $muestra->datos_priorizacion = ['identificacion' => 'confirmada', 'aptitud' => 'apta', 'urgencia' => 'ordinaria'];
        }
        $muestra->save();

        return $muestra;
    }
}
