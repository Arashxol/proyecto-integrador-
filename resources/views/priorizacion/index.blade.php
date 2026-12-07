@extends('layouts.app')
@section('title', 'Priorización de muestras - DIALAB')
@section('top_title', 'Priorización de muestras')
@section('top_subtitle', 'Cola operativa del laboratorio')

@section('content')
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <nav class="nav nav-pills gap-2" aria-label="Colas de priorización">
        <a href="{{ route('priorizacion.index') }}" class="nav-link {{ $revision ? '' : 'active' }}" @unless($revision) aria-current="page" @endunless>Procesamiento</a>
        <a href="{{ route('priorizacion.index', ['vista' => 'revision']) }}" class="nav-link {{ $revision ? 'active' : '' }}" @if($revision) aria-current="page" @endif>Requiere revisión</a>
    </nav>
    @if(auth()->user()->rol === 'Administrador')
        <a class="btn btn-outline-primary" href="{{ route('priorizacion.reglas') }}"><i class="bi bi-sliders"></i> Reglas y parámetros</a>
    @endif
</div>

<section class="card shadow-sm">
    <div class="card-header bg-white">
        <h1 class="h5 mb-0">{{ $revision ? 'Muestras por revisar' : 'Muestras elegibles para procesamiento' }} <span class="badge text-bg-secondary">{{ $muestras->total() }}</span></h1>
        <small class="text-muted">Recolección y recepción en {{ config('priorizacion.zona_horaria') }}.</small>
    </div>
    <form method="GET" action="{{ route('priorizacion.index') }}" class="card-body border-bottom">
        @if($revision)<input type="hidden" name="vista" value="revision">@endif
        <div class="row g-2 align-items-end">
            <div class="col-md">
                <label for="buscar" class="form-label">Muestra, orden o examen</label>
                <input id="buscar" name="buscar" value="{{ request('buscar') }}" class="form-control" maxlength="120">
            </div>
            <div class="col-sm-auto">
                <label for="tipo" class="form-label">Tipo de muestra</label>
                <select id="tipo" name="tipo" class="form-select">
                    <option value="">Todos</option>
                    @foreach(App\Services\Priorizacion\MotorPriorizacion::TIPOS as $tipo)
                        <option @selected(request('tipo') === $tipo)>{{ $tipo }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-auto">
                <label for="urgencia" class="form-label">Urgencia registrada</label>
                <select id="urgencia" name="urgencia" class="form-select">
                    <option value="">Todas</option>
                    <option value="ordinaria" @selected(request('urgencia') === 'ordinaria')>Ordinaria</option>
                    <option value="autorizada" @selected(request('urgencia') === 'autorizada')>Autorizada</option>
                </select>
            </div>
            @unless($revision)
                <div class="col-sm-auto">
                    <label for="prioridad" class="form-label">Prioridad efectiva</label>
                    <select id="prioridad" name="prioridad" class="form-select">
                        <option value="">Todas</option>
                        @foreach(['urgente', 'preferente', 'rutinaria'] as $prioridad)
                            <option value="{{ $prioridad }}" @selected(request('prioridad') === $prioridad)>{{ ucfirst($prioridad) }}</option>
                        @endforeach
                    </select>
                </div>
            @endunless
            <div class="col-auto">
                <button class="btn btn-primary" type="submit">Filtrar</button>
                <a class="btn btn-outline-secondary" href="{{ route('priorizacion.index', $revision ? ['vista' => 'revision'] : []) }}">Limpiar</a>
            </div>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col">Posición</th><th scope="col">Muestra</th><th scope="col">Examen</th>
                    <th scope="col">Urgencia</th><th scope="col">Recolección</th><th scope="col">Recepción</th>
                    <th scope="col">Espera</th><th scope="col">Entrega</th><th scope="col">Prioridad</th>
                    <th scope="col">Explicación</th>
                </tr>
            </thead>
            <tbody>
                @forelse($muestras as $muestra)
                    @php
                        $evaluacion = $muestra->evaluacionPrioridad;
                        $vigente = $cola->esVigente($muestra, $config, $ahora);
                        $regla = $vigente ? collect($evaluacion->traza['activadas'])->firstWhere('fase', $revision ? 'integridad' : 'prioridad') : null;
                        if ($vigente && $revision && !$regla) {
                            $regla = collect($evaluacion->traza['activadas'])->firstWhere('fase', 'aptitud');
                        }
                    @endphp
                    <tr>
                        <td>{{ $muestra->posicion ?? '—' }}</td>
                        <td>
                            <a class="fw-semibold" href="{{ route('priorizacion.show', $muestra) }}">{{ $muestra->codigo_muestra }}</a>
                            <small class="d-block">{{ $muestra->orden->codigo_orden }}</small>
                            @if(!$revision && $vigente && in_array(auth()->user()->rol, ['Administrador', 'Bioquimico'], true))
                                <a class="btn btn-sm btn-outline-primary mt-2 text-nowrap" href="{{ route('priorizacion.resultado', $muestra) }}">
                                    Registrar resultado
                                </a>
                            @endif
                        </td>
                        <td>{{ $muestra->tipoAnalisis->nombre }}<br><small>{{ $muestra->tipo_muestra }}</small></td>
                        <td>{{ ucfirst($muestra->datos_priorizacion['urgencia'] ?? 'Sin registrar') }}</td>
                        <td>{{ $muestra->fecha_recoleccion?->setTimezone(config('priorizacion.zona_horaria'))->format('d/m/Y H:i') ?? '—' }}</td>
                        <td>{{ $muestra->fecha_recepcion?->setTimezone(config('priorizacion.zona_horaria'))->format('d/m/Y H:i') ?? 'Sin registrar' }}</td>
                        <td>{{ $muestra->fecha_recepcion?->lte($ahora) ? floor($muestra->fecha_recepcion->diffInMinutes($ahora)).' min' : '—' }}</td>
                        <td>{{ $muestra->orden->fecha_entrega_estimada ?? '—' }}</td>
                        <td>
                            @if($revision)
                                <span class="badge text-bg-warning">Requiere revisión</span>
                            @else
                                @include('priorizacion.prioridad', ['prioridad' => $evaluacion->efectiva])
                                @if($evaluacion->traza['manual']['vigente'] ?? false)
                                    <small class="d-block">Manual · Calculada: {{ $evaluacion->calculada }}</small>
                                @endif
                            @endif
                        </td>
                        <td>
                            @if($vigente)
                                {{ $regla['explicacion'] ?? 'Consulta el detalle de la evaluación.' }}
                                <small class="d-block text-muted">Verificada {{ $evaluacion->verificado_en->format('d/m/Y H:i') }}</small>
                            @else
                                @if(!$evaluacion)
                                    Evaluación todavía no disponible.
                                @elseif(!$evaluacion->verificado_en)
                                    No se pudo completar la última verificación.
                                @else
                                    Evaluación desactualizada.
                                @endif
                                @if($evaluacion)<small class="d-block text-muted">Última evaluación {{ $evaluacion->evaluado_en->format('d/m/Y H:i') }}</small>@endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center py-4 text-muted">No hay muestras para los filtros seleccionados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($muestras->hasPages())
        <div class="card-footer">{{ $muestras->links() }}</div>
    @endif
</section>
@endsection
