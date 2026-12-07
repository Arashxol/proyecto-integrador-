@extends('layouts.app')
@section('title', 'Registrar resultado - DIALAB')
@section('top_title', 'Registrar resultado')
@section('top_subtitle', $muestra->codigo_muestra.' · '.$muestra->tipoAnalisis->nombre)

@section('content')
<form method="POST" action="{{ route('priorizacion.guardar_resultado', $muestra) }}" class="card shadow-sm">
    @csrf
    <div class="card-header bg-white">
        <h1 class="h5 mb-0">{{ $muestra->tipoAnalisis->nombre }}</h1>
    </div>
    <div class="card-body">
        <dl class="row pb-2 border-bottom">
            <dt class="col-sm-3">Paciente</dt>
            <dd class="col-sm-9">{{ $muestra->orden->paciente->nombre_completo }}</dd>
            <dt class="col-sm-3">Orden</dt>
            <dd class="col-sm-9">{{ $muestra->orden->codigo_orden }}</dd>
            <dt class="col-sm-3">Muestra</dt>
            <dd class="col-sm-9">{{ $muestra->codigo_muestra }} · {{ $muestra->tipo_muestra }}</dd>
        </dl>
        @include('resultados.campos-individuales', ['conservarEntrada' => true])
    </div>
    <div class="card-footer bg-white d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-success">Guardar y validar</button>
        <a class="btn btn-outline-secondary" href="{{ route('priorizacion.index') }}">Volver a Procesamiento</a>
    </div>
</form>
@endsection
