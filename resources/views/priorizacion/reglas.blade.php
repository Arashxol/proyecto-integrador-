@extends('layouts.app')
@section('title', 'Reglas de priorización - DIALAB')
@section('top_title', 'Reglas de priorización')
@section('top_subtitle', 'Configuración v'.$config['version'])

@section('content')
@php
    $parametros = $config['parametros'];
    $tipos = App\Services\Priorizacion\MotorPriorizacion::TIPOS;
@endphp
<a href="{{ route('priorizacion.index') }}" class="btn btn-outline-secondary mb-3">Volver a la cola</a>

<form class="card shadow-sm mb-3" method="POST" action="{{ route('priorizacion.parametros') }}">
    @csrf
    <input type="hidden" name="version" value="{{ $config['version'] }}">
    <div class="card-header bg-white"><h1 class="h5 mb-0">Parámetros operativos</h1></div>
    <div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label" for="desempate">Desempate</label>
            <select id="desempate" name="desempate" class="form-select">
                <option value="recepcion" @selected(old('desempate', $parametros['desempate'] ?? 'recepcion') === 'recepcion')>Recepción más antigua</option>
                <option value="entrega" @selected(old('desempate', $parametros['desempate'] ?? 'recepcion') === 'entrega')>Entrega más próxima</option>
            </select>
        </div>
        <div class="col-md-8">
            <fieldset>
                <legend class="form-label">Reglas configurables activas</legend>
                @foreach(App\Services\Priorizacion\MotorPriorizacion::REGLAS_CONFIGURABLES as $codigo)
                    <div class="form-check form-check-inline">
                        <input id="{{ $codigo }}" name="activas[]" value="{{ $codigo }}" type="checkbox" class="form-check-input"
                            @checked(in_array($codigo, old('activas', array_keys(array_filter($parametros['activas'] ?? []))), true))>
                        <label for="{{ $codigo }}" class="form-check-label">{{ $reglas[$codigo]['nombre'] }}</label>
                    </div>
                @endforeach
            </fieldset>
        </div>
        <div class="col-md-4">
            <label for="aviso-entrega" class="form-label">Ventana de entrega (minutos)</label>
            <input id="aviso-entrega" type="number" min="1" name="aviso_entrega" value="{{ old('aviso_entrega', $parametros['aviso_entrega'] ?? '') }}" class="form-control">
        </div>
        <div class="col-md-8">
            <label for="fuente-plazo" class="form-label">Fuente aprobada del plazo</label>
            <input id="fuente-plazo" name="fuente_plazo" value="{{ old('fuente_plazo', $parametros['fuente_plazo'] ?? '') }}" maxlength="500" class="form-control">
        </div>
        <div class="col-md-4">
            <label for="espera-maxima" class="form-label">Umbral de espera (minutos)</label>
            <input id="espera-maxima" type="number" min="1" name="espera_maxima" value="{{ old('espera_maxima', $parametros['espera_maxima'] ?? '') }}" class="form-control">
        </div>
        <div class="col-md-3">
            <label for="prioridad-espera" class="form-label">Prioridad por espera</label>
            <select id="prioridad-espera" name="prioridad_espera" class="form-select">
                <option value="">Sin configurar</option>
                @foreach(['preferente', 'urgente'] as $prioridad)
                    <option value="{{ $prioridad }}" @selected(old('prioridad_espera', $parametros['prioridad_espera'] ?? '') === $prioridad)>{{ ucfirst($prioridad) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-5">
            <label for="fuente-espera" class="form-label">Fuente aprobada de la espera</label>
            <input id="fuente-espera" name="fuente_espera" value="{{ old('fuente_espera', $parametros['fuente_espera'] ?? '') }}" maxlength="500" class="form-control">
        </div>
    </div>
    <div class="card-footer bg-white"><button class="btn btn-primary" type="submit">Guardar parámetros</button></div>
</form>

<section class="card shadow-sm mb-3">
    <div class="card-header bg-white"><h2 class="h5 mb-0">Protocolos de conservación</h2></div>
    <form method="POST" action="{{ route('priorizacion.protocolo') }}" class="card-body border-bottom">
        @csrf
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="version" value="{{ $config['version'] }}">
        <div class="row g-3">
            <div class="col-md-5">
                <label for="examen" class="form-label">Examen</label>
                <select id="examen" name="examen" class="form-select" required>
                    <option value="">Selecciona</option>
                    @foreach($examenes as $id => $examen)
                        <option value="{{ $id }}" @selected((string) old('examen') === (string) $id)>{{ $examen }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="tipo" class="form-label">Tipo de muestra</label>
                <select id="tipo" name="tipo" class="form-select" required>
                    <option value="">Selecciona</option>
                    @foreach($tipos as $tipo)
                        <option @selected(old('tipo') === $tipo)>{{ $tipo }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="base" class="form-label">Contar desde</label>
                <select id="base" name="base" class="form-select" required>
                    <option value="">Selecciona</option>
                    <option value="recoleccion" @selected(old('base') === 'recoleccion')>Recolección</option>
                    <option value="recepcion" @selected(old('base') === 'recepcion')>Recepción</option>
                </select>
            </div>
            <div class="col-md-4">
                <label for="limite" class="form-label">Límite aprobado (minutos)</label>
                <input type="number" id="limite" name="limite" min="1" value="{{ old('limite') }}" class="form-control" required>
            </div>
            <div class="col-md-4">
                <label for="aviso" class="form-label">Ventana de aviso (minutos)</label>
                <input type="number" id="aviso" name="aviso" min="1" value="{{ old('aviso') }}" class="form-control">
            </div>
            <div class="col-md-4">
                <label for="prioridad" class="form-label">Prioridad en la ventana</label>
                <select id="prioridad" name="prioridad" class="form-select">
                    <option value="">Sin configurar</option>
                    @foreach(['preferente', 'urgente'] as $prioridad)
                        <option @selected(old('prioridad') === $prioridad)>{{ $prioridad }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label for="fuente" class="form-label">Fuente y versión del protocolo aprobado</label>
                <input id="fuente" name="fuente" value="{{ old('fuente') }}" maxlength="500" class="form-control" required>
            </div>
            <div class="col-12"><button class="btn btn-primary" type="submit">Guardar protocolo para examen y tipo</button></div>
        </div>
    </form>
    <ul class="list-group list-group-flush">
        @forelse($parametros['protocolos'] ?? [] as $clave => $protocolo)
            @php([$examenId, $tipo] = explode('|', $clave))
            <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <strong>{{ $examenes[$examenId] ?? 'Examen '.$examenId }} · {{ $tipo }}</strong>
                    <div>{{ $protocolo['limite'] }} min desde {{ $protocolo['base'] }} · Ventana {{ $protocolo['aviso'] ?? '—' }} min · v{{ $protocolo['version'] }}</div>
                    <small>{{ $protocolo['fuente'] }} · Usuario #{{ $protocolo['usuario_id'] }} · {{ $protocolo['fecha'] }}</small>
                </div>
                <form method="POST" action="{{ route('priorizacion.protocolo') }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $config['version'] }}">
                    <input type="hidden" name="examen" value="{{ $examenId }}">
                    <input type="hidden" name="tipo" value="{{ $tipo }}">
                    <button type="submit" name="accion" value="retirar" class="btn btn-sm btn-outline-danger">Retirar</button>
                </form>
            </li>
        @empty
            <li class="list-group-item text-muted">Sin protocolos aprobados registrados.</li>
        @endforelse
    </ul>
</section>

<section class="card shadow-sm">
    <div class="card-header bg-white"><h2 class="h5 mb-0">Catálogo de reglas</h2></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr>
                <th scope="col">Regla</th><th scope="col">Condiciones y acción</th><th scope="col">Fase y precedencia</th>
                <th scope="col">Estado</th><th scope="col">Fuente y cambio</th>
            </tr></thead>
            <tbody>
                @foreach($reglas as $regla)
                    <tr>
                        <td><strong>{{ $regla['codigo'] }} · {{ $regla['nombre'] }}</strong><div class="small">{{ $regla['descripcion'] }}</div></td>
                        <td class="small">
                            @foreach($regla['condiciones'] as [$campo, $operador, $esperado])
                                <div>{{ $campo }} · {{ $operador }} · {{ is_bool($esperado) ? ($esperado ? 'Sí' : 'No') : $esperado }}</div>
                            @endforeach
                            @foreach($regla['accion'] as $campo => $valor)
                                <div class="fw-semibold">{{ ucfirst($campo) }} · {{ $valor }}</div>
                            @endforeach
                        </td>
                        <td>{{ ucfirst($regla['fase']) }} · {{ $regla['precedencia'] }}</td>
                        <td><span class="badge {{ $regla['activa'] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $regla['activa'] ? 'Activa' : 'Inactiva' }}</span></td>
                        <td class="small">
                            {{ $regla['fuente'] }}
                            <div>v{{ $regla['version'] }} · {{ $regla['usuario_id'] ? 'Usuario #'.$regla['usuario_id'] : 'Sistema' }} · {{ $regla['fecha'] }}</div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endsection
