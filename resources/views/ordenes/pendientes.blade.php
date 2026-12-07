@extends('layouts.app')
@section('title','Órdenes Pendientes - DIALAB')
@section('top_title','Órdenes Pendientes')
@section('top_subtitle','Lista de trabajo del laboratorio')

@section('content')
<form method="GET" action="{{ route('ordenes.pendientes') }}" class="card card-body shadow-sm mb-3">
    <div class="row g-3 align-items-end">
        <div class="col-12 col-lg-5">
            <label class="form-label" for="orden-buscar">Buscar orden</label>
            <input id="orden-buscar" name="buscar" value="{{ $filtros['buscar'] ?? '' }}" class="form-control" placeholder="Código, paciente, CI o análisis" maxlength="150">
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label" for="orden-estado">Estado</label>
            <select id="orden-estado" name="estado" class="form-select">
                <option value="">Todos</option>
                @foreach($estados as $estado)
                    <option @selected(($filtros['estado'] ?? '') === $estado)>{{ $estado }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label" for="orden-fecha">Fecha de solicitud</label>
            <input id="orden-fecha" type="date" name="fecha" value="{{ $filtros['fecha'] ?? '' }}" class="form-control">
        </div>
        <div class="col-12 col-lg-3 d-flex gap-2">
            <button class="btn btn-primary">Filtrar</button>
            <a class="btn btn-outline-secondary" href="{{ route('ordenes.pendientes') }}">Limpiar</a>
        </div>
    </div>
</form>
<div class="card shadow-sm">
<div class="card-header bg-white d-flex justify-content-between"><span><i class="bi bi-clipboard2-pulse"></i> Lista de trabajo</span><span class="badge bg-primary">{{ $ordenesPendientes->total() }} órdenes</span></div>
<div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Orden</th><th>Paciente</th><th>Exámenes</th><th>Fecha</th><th class="text-center">Acción</th></tr></thead><tbody>
@forelse($ordenesPendientes as $orden)
<tr><td class="fw-semibold">{{ $orden->codigo_orden }}</td><td>{{ $orden->paciente->nombre_completo }}<br><small class="text-muted">CI: {{ $orden->paciente->ci }}</small></td><td>@foreach($orden->muestras as $muestra)<span class="badge bg-secondary mb-1">{{ $muestra->tipoAnalisis->nombre }}</span> @endforeach</td><td>{{ \Carbon\Carbon::parse($orden->fecha_solicitud)->format('d/m/Y') }}</td><td class="text-center"><button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modalOrden{{ $orden->id }}"><i class="bi bi-pencil"></i> Resultados</button></td></tr>

<div class="modal fade" id="modalOrden{{ $orden->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
<div class="modal-header bg-success text-white"><h5 class="modal-title">Registrar Resultados — {{ $orden->codigo_orden }}</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
<form action="{{ route('laboratorio.guardar_resultados', $orden->id) }}" method="POST">@csrf
<div class="modal-body bg-light">
<p><strong>Paciente:</strong> {{ $orden->paciente->nombre_completo }}</p>
@foreach($orden->muestras as $muestra)
@if(!$muestra->resultado)
<p class="alert alert-warning">La muestra {{ $muestra->codigo_muestra }} requiere captura individual desde el panel de laboratorio.</p>
@continue
@endif
<div class="card mb-3"><div class="card-header bg-white fw-semibold">{{ $muestra->tipoAnalisis->nombre }}</div><div class="card-body row">
@php($campoId = 'resultado-orden-' . $muestra->resultado->id)
<div class="col-md-6 mb-2">
    <label for="{{ $campoId }}" class="form-label fw-bold text-success">Resultado *</label>
    <input id="{{ $campoId }}" type="text" name="resultados[{{ $muestra->resultado->id }}][valor]"
           class="form-control" required placeholder="Ej: 95 mg/dL" data-alerta-resultado aria-describedby="{{ $campoId }}-aviso">
    @include('resultados.aviso-referencia', ['referencia' => $muestra->tipoAnalisis->valores_referencia])
</div>
<div class="col-md-6 mb-2"><label class="form-label">Referencia</label><input type="text" class="form-control bg-light" value="{{ $muestra->tipoAnalisis->valores_referencia }}" readonly></div>
<div class="col-12"><label class="form-label">Interpretación</label><input type="text" name="resultados[{{ $muestra->resultado->id }}][interpretacion]" class="form-control" placeholder="Opcional"></div>
</div></div>
@endforeach
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
    @if($orden->muestras->contains(fn ($muestra) => $muestra->resultado !== null))
        <button type="submit" class="btn btn-success">Guardar y Completar</button>
    @endif
</div>
</form>
</div></div></div>
@empty<tr><td colspan="5" class="text-center py-4 text-muted">No se encontraron órdenes pendientes con estos filtros.</td></tr>@endforelse
</tbody></table></div>
@if($ordenesPendientes->hasPages())
    <div class="card-footer">{{ $ordenesPendientes->onEachSide(1)->links() }}</div>
@endif
</div>
@endsection
