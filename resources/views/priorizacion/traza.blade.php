<ul class="list-group list-group-flush">
    @foreach($evaluacion->traza['activadas'] as $regla)
        <li class="list-group-item px-0">
            <strong>{{ $regla['codigo'] }} · {{ $regla['nombre'] }}</strong>
            <small class="text-muted">v{{ $regla['version'] }} · precedencia {{ $regla['precedencia'] }}</small>
            @if(isset($regla['accion']['prioridad']))<span class="badge text-bg-light">{{ ucfirst($regla['accion']['prioridad']) }}</span>@endif
            <div>{{ $regla['explicacion'] }}</div>
            <small class="d-block text-muted">Criterio: {{ $regla['fuente'] }}</small>
        </li>
    @endforeach
</ul>
@if($evaluacion->traza['sin_datos'])
    <p class="small mb-1">Reglas sin datos suficientes</p>
    <ul class="small mb-2">
        @foreach($evaluacion->traza['sin_datos'] as $codigo => $campos)
            <li>{{ $codigo }} · {{ str_replace('_', ' ', implode(', ', $campos)) }}</li>
        @endforeach
    </ul>
@endif
@if($evaluacion->traza['protocolo'])
    <p class="small mb-1">Protocolo de conservación v{{ $evaluacion->traza['protocolo']['version'] ?? 1 }} · {{ $evaluacion->traza['protocolo']['fuente'] }}</p>
@endif
<details class="small mt-2">
    <summary>Hechos registrados</summary>
    <dl class="row mb-0 mt-2">
        @foreach($evaluacion->traza['entrada'] as $nombre => $valor)
            <dt class="col-sm-5">{{ ucfirst(str_replace('_', ' ', $nombre)) }}</dt>
            <dd class="col-sm-7">{{ is_bool($valor) ? ($valor ? 'Sí' : 'No') : ($valor ?? 'Desconocido') }}</dd>
        @endforeach
    </dl>
</details>
