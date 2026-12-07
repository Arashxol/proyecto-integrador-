@extends('layouts.app')
@section('title', 'Priorización de '.$muestra->codigo_muestra)
@section('top_title', 'Priorización de '.$muestra->codigo_muestra)
@section('top_subtitle', $muestra->tipoAnalisis->nombre.' · '.$muestra->tipo_muestra.' · '.$muestra->orden->codigo_orden)

@section('content')
<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-outline-secondary" href="{{ route('priorizacion.index') }}">Volver a la cola</a>
    <a class="btn btn-outline-secondary" href="{{ route('muestras.show', $muestra) }}">Ver muestra</a>
</div>

@if($candidata && $desactualizada)
    <p class="alert alert-warning">La evaluación está desactualizada o no pudo completarse. La muestra permanece fuera de la cola de procesamiento hasta su verificación.</p>
@elseif(!$candidata)
    <p class="alert alert-secondary">La muestra está fuera de la cola por su estado o por el estado de la orden o del resultado.</p>
@endif

<section class="card shadow-sm mb-3">
    <div class="card-header bg-white"><h1 class="h5 mb-0">Evaluación más reciente</h1></div>
    <div class="card-body">
        @if($actual)
            <div class="d-flex flex-wrap gap-3 mb-2">
                <span>Calculada @include('priorizacion.prioridad', ['prioridad' => $actual->calculada])</span>
                <span>Efectiva @include('priorizacion.prioridad', ['prioridad' => $actual->efectiva])</span>
                @if($actual->estado === 'revision')<span class="badge text-bg-warning">Requiere revisión</span>@endif
            </div>
            <p class="small text-muted mb-2">
                Evaluada {{ $actual->evaluado_en->format('d/m/Y H:i:s') }} · Verificada {{ $actual->verificado_en?->format('d/m/Y H:i:s') ?? 'pendiente' }} · Configuración v{{ $actual->version_configuracion }}
            </p>
            @if($actual->traza['manual']['vigente'] ?? false)
                <p class="small mb-2">Cambio manual vigente hasta {{ $actual->traza['manual']['vence_en'] }}. La aptitud sigue condicionando el ingreso a la cola.</p>
            @endif
            @include('priorizacion.traza', ['evaluacion' => $actual])
        @else
            <p class="mb-0 text-muted">Sin evaluaciones registradas.</p>
        @endif
    </div>
</section>

@if($candidata && in_array(auth()->user()->rol, ['Administrador', 'Bioquimico'], true))
<div class="row g-3 mb-3">
    <section class="col-lg">
        <form class="card shadow-sm h-100" method="POST" action="{{ route('priorizacion.datos', $muestra) }}">
            @csrf
            <div class="card-header bg-white"><h2 class="h6 mb-0">Registro de recepción y aptitud</h2></div>
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="fecha-recepcion">Fecha de recepción ({{ config('priorizacion.zona_horaria') }})</label>
                    <input id="fecha-recepcion" name="fecha_recepcion" type="datetime-local" step="1"
                           class="form-control @error('fecha_recepcion') is-invalid @enderror"
                           aria-describedby="fecha-recepcion-ayuda{{ $errors->has('fecha_recepcion') ? ' fecha-recepcion-error' : '' }}"
                           value="{{ old('fecha_recepcion', $muestra->fecha_recepcion?->setTimezone(config('priorizacion.zona_horaria'))->format('Y-m-d\TH:i:s')) }}">
                    <div id="fecha-recepcion-ayuda" class="form-text">Recolección registrada: {{ $muestra->fecha_recoleccion?->setTimezone(config('priorizacion.zona_horaria'))->format('d/m/Y H:i:s') ?? 'Sin registrar' }}.</div>
                    @error('fecha_recepcion')<div id="fecha-recepcion-error" class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                @foreach([
                    'identificacion' => ['Identificación', ['confirmada' => 'Confirmada', 'inconsistente' => 'Inconsistente']],
                    'aptitud' => ['Aptitud verificada', ['apta' => 'Apta', 'no_apta' => 'No apta']],
                    'urgencia' => ['Urgencia registrada', ['ordinaria' => 'Ordinaria', 'autorizada' => 'Autorizada']],
                ] as $campo => [$etiqueta, $opciones])
                    <div class="col-md-6">
                        <label for="{{ $campo }}" class="form-label">{{ $etiqueta }}</label>
                        <select id="{{ $campo }}" name="{{ $campo }}" class="form-select">
                            <option value="">Desconocida</option>
                            @foreach($opciones as $valor => $texto)
                                <option value="{{ $valor }}" @selected(old($campo, $muestra->datos_priorizacion[$campo] ?? null) === $valor)>{{ $texto }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="col-12">
                    <label for="urgencia-motivo" class="form-label">Justificación operativa de la urgencia</label>
                    <textarea id="urgencia-motivo" name="urgencia_motivo" maxlength="500" rows="2"
                              class="form-control @error('urgencia_motivo') is-invalid @enderror"
                              aria-describedby="urgencia-motivo-ayuda{{ $errors->has('urgencia_motivo') ? ' urgencia-motivo-error' : '' }}">{{ old('urgencia_motivo', $muestra->datos_priorizacion['urgencia_motivo'] ?? '') }}</textarea>
                    <div id="urgencia-motivo-ayuda" class="form-text">Selecciona Autorizada y escribe el motivo para registrar la urgencia de la muestra.</div>
                    @error('urgencia_motivo')<div id="urgencia-motivo-error" class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="card-footer bg-white"><button class="btn btn-primary" type="submit">Guardar datos</button></div>
        </form>
    </section>
    @push('scripts')
        <script>
            (() => {
                const urgencia = document.getElementById('urgencia');
                const motivo = document.getElementById('urgencia-motivo');
                function actualizarMotivo() {
                    motivo.required = urgencia.value === 'autorizada';
                    motivo.disabled = !motivo.required;
                }
                urgencia.addEventListener('change', actualizarMotivo);
                actualizarMotivo();
            })();
        </script>
    @endpush
    @if($actual?->estado === 'procesable' || ($actual->traza['manual']['vigente'] ?? false))
        <section class="col-lg">
            <form class="card shadow-sm h-100" method="POST" action="{{ route('priorizacion.manual', $muestra) }}">
                @csrf
                <div class="card-header bg-white"><h2 class="h6 mb-0">Prioridad manual</h2></div>
                <div class="card-body row g-3">
                    @if($actual->estado === 'procesable')
                        <div class="col-md-6">
                            <label for="prioridad-manual" class="form-label">Nueva prioridad</label>
                            <select id="prioridad-manual" name="prioridad" class="form-select">
                                <option value="">Selecciona</option>
                                @foreach(['urgente', 'preferente', 'rutinaria'] as $prioridad)
                                    <option value="{{ $prioridad }}" @selected(old('prioridad') === $prioridad)>{{ ucfirst($prioridad) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="vence-en" class="form-label">Vigente hasta ({{ config('app.timezone') }})</label>
                            <input type="datetime-local" id="vence-en" name="vence_en" value="{{ old('vence_en') }}" class="form-control">
                        </div>
                    @endif
                    <div class="col-12">
                        <label for="motivo" class="form-label">Justificación</label>
                        <textarea id="motivo" name="motivo" maxlength="500" required class="form-control" rows="2">{{ old('motivo') }}</textarea>
                    </div>
                </div>
                <div class="card-footer bg-white d-flex flex-wrap gap-2">
                    @if($actual->estado === 'procesable')<button class="btn btn-primary" name="accion" value="asignar">Aplicar prioridad</button>@endif
                    @if($actual->traza['manual']['vigente'] ?? false)<button class="btn btn-outline-secondary" name="accion" value="retirar">Retirar cambio</button>@endif
                </div>
            </form>
        </section>
    @endif
</div>
@endif

<section class="card shadow-sm mb-3">
    <div class="card-header bg-white"><h2 class="h6 mb-0">Historial de evaluaciones</h2></div>
    <div class="card-body">
        @forelse($historial as $evaluacion)
            <details class="border-bottom py-2">
                <summary>
                    {{ $evaluacion->evaluado_en->format('d/m/Y H:i:s') }} · v{{ $evaluacion->version_configuracion }} · {{ ucfirst($evaluacion->estado) }}
                    · Calculada {{ $evaluacion->calculada ?? '—' }} · Efectiva {{ $evaluacion->efectiva ?? '—' }}
                </summary>
                @include('priorizacion.traza')
            </details>
        @empty
            <p class="text-muted mb-0">Sin historial.</p>
        @endforelse
        @if($historial->hasPages())<div class="mt-3">{{ $historial->links() }}</div>@endif
    </div>
</section>

<section class="card shadow-sm">
    <div class="card-header bg-white"><h2 class="h6 mb-0">Historial de cambios manuales</h2></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th scope="col">Fecha</th><th scope="col">Usuario</th><th scope="col">Anterior</th><th scope="col">Nueva</th><th scope="col">Vencimiento</th><th scope="col">Justificación</th></tr></thead>
            <tbody>
                @forelse($cambios as $cambio)
                    <tr>
                        <td>{{ $cambio->registrado_en }}</td><td>{{ $cambio->usuario ?? 'Cuenta retirada' }}</td>
                        <td>{{ $cambio->anterior ?? '—' }}</td><td>{{ $cambio->nueva ?? '—' }}</td>
                        <td>{{ $cambio->vence_en ?? 'Retiro manual' }}</td><td>{{ $cambio->motivo }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">Sin cambios manuales.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($cambios->hasPages())<div class="card-footer">{{ $cambios->links() }}</div>@endif
</section>
@endsection
