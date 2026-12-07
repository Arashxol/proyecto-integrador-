@extends('layouts.app')
@section('title', 'Mi portal - DIALAB')
@section('top_title', 'Mi portal')
@section('top_subtitle', 'Citas y resultados de laboratorio')

@section('content')
@if(!$pacienteData)
    <section class="card shadow-sm" id="resultados">
        <div class="card-body p-4">
            <h1 class="h4">Tu cuenta todavía no está vinculada</h1>
            <p class="text-muted mb-0">Pide al laboratorio que confirme tu identidad y vincule tu ficha con {{ auth()->user()->email }}. Una vez vinculada, aquí podrás consultar tus citas y resultados.</p>
        </div>
    </section>
@else
    <section class="card bg-primary-subtle border-0 mb-4">
        <div class="card-body p-3 p-md-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h1 class="h3 mb-1">Hola, {{ $pacienteData->nombre_completo }}</h1>
                <p class="mb-0 text-muted">Consulta tus análisis y organiza tu visita al laboratorio.</p>
            </div>
            <a class="btn btn-primary" href="{{ route('paciente.citas.index') }}">
                <i class="bi bi-calendar-plus me-1" aria-hidden="true"></i> Mis citas
            </a>
        </div>
    </section>

    <section class="card shadow-sm mb-4" aria-labelledby="proxima-cita">
        <div class="card-body p-3 p-md-4">
            <h2 class="h5" id="proxima-cita">Próxima cita</h2>
            @if($proximaCita)
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <strong>{{ $proximaCita->tipo }}</strong>
                    <span class="badge {{ $proximaCita->estado === 'Confirmada' ? 'text-bg-success' : 'text-bg-warning' }}">{{ $proximaCita->estado }}</span>
                </div>
                <p class="mt-1 mb-0 text-muted">{{ $proximaCita->fecha->format('d/m/Y') }} a las {{ $proximaCita->hora->format('H:i') }}</p>
            @else
                <p class="text-muted mb-0">No tienes citas próximas. <a href="{{ route('paciente.citas.index') }}">Solicitar una cita</a></p>
            @endif
        </div>
    </section>

    <section id="resultados" aria-labelledby="historial-resultados" style="scroll-margin-top: 6rem">
        <h2 class="h5 mb-3" id="historial-resultados">Mis análisis y resultados</h2>

        @forelse($ordenes as $orden)
            <details class="card shadow-sm mb-3" @if($loop->first) open @endif>
                <summary class="card-header bg-white">
                    <strong>{{ $orden->codigo_orden }}</strong>
                    <span class="text-muted ms-2">{{ \Illuminate\Support\Carbon::parse($orden->fecha_solicitud)->format('d/m/Y') }}</span>
                    <span class="badge text-bg-light border ms-2">{{ $orden->estado }}</span>
                </summary>
                <ul class="list-group list-group-flush">
                    @forelse($orden->muestras as $muestra)
                        <li class="list-group-item px-3 px-md-4 py-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                <div>
                                    <h3 class="h6 mb-1">{{ $muestra->tipoAnalisis?->nombre ?? 'Análisis' }}</h3>
                                    <p class="text-muted small mb-0">{{ $muestra->tipo_muestra }} · {{ $muestra->codigo_muestra }}</p>
                                </div>
                                @if($muestra->resultado)
                                    <span class="badge text-bg-success">Validado</span>
                                @else
                                    <span class="badge text-bg-light border">{{ $muestra->estado === 'En Analisis' ? 'En análisis' : $muestra->estado }}</span>
                                @endif
                            </div>
                            @if($muestra->resultado)
                                <dl class="row g-2 mb-2 mt-2">
                                    <div class="col-12 col-sm-6">
                                        <dt class="small text-muted">Resultado</dt>
                                        <dd class="fw-semibold mb-0">{{ $muestra->resultado->resultado }}</dd>
                                    </div>
                                    @if($muestra->resultado->valores_referencia)
                                        <div class="col-12 col-sm-6">
                                            <dt class="small text-muted">Referencia</dt>
                                            <dd class="mb-0">{{ $muestra->resultado->valores_referencia }}</dd>
                                        </div>
                                    @endif
                                </dl>
                                <a href="{{ route('laboratorio.imprimir', $muestra) }}" class="btn btn-sm btn-outline-primary">Ver informe</a>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Esta orden aún no tiene muestras registradas.</li>
                    @endforelse
                </ul>
            </details>
        @empty
            <div class="card card-body text-muted">Todavía no tienes análisis registrados.</div>
        @endforelse
        {{ $ordenes->fragment('resultados')->onEachSide(1)->links() }}
    </section>
@endif
@endsection
