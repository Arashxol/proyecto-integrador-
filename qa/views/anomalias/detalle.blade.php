@extends('layouts.app')

@section('title', 'Análisis de ejecución #' . $ejecucion->id)

@section('content')
<div class="container-fluid py-3">

  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h3 class="mb-1">Análisis de la ejecución #{{ $ejecucion->id }}</h3>
      <div class="text-muted small">
        {{ $ejecucion->suite_label }} · {{ $ejecucion->tipo }} · {{ $ejecucion->inicio }}
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="{{ route('qa.anomalias') }}" class="btn btn-outline-secondary btn-sm">Volver</a>
      <a href="{{ route('qa.anomalias.comparar', ['a' => $ejecucion->id]) }}" class="btn btn-primary btn-sm">Comparar con otra ejecución</a>
    </div>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-2"><div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="text-muted small text-uppercase">Casos</div><div class="fs-4 fw-bold">{{ $ejecucion->total }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="text-muted small text-uppercase">PASS</div><div class="fs-4 fw-bold text-success">{{ $ejecucion->pass }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="text-muted small text-uppercase">FAIL</div><div class="fs-4 fw-bold text-danger">{{ $ejecucion->fail }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="text-muted small text-uppercase">% Éxito</div><div class="fs-4 fw-bold">{{ number_format($ejecucion->pct_exito, 1) }}%</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="text-muted small text-uppercase">Duración</div><div class="fs-4 fw-bold">{{ $ejecucion->duracion }} s</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card shadow-sm h-100"><div class="card-body py-2">
      <div class="text-muted small text-uppercase">Casos anómalos</div>
      <div class="fs-4 fw-bold {{ $analisis['resumen']['casos_anomalos'] ? 'text-danger' : 'text-success' }}">{{ $analisis['resumen']['casos_anomalos'] }}</div>
    </div></div></div>
  </div>

  <div class="alert {{ $analisis['global']['es_anomalia'] ? 'alert-danger' : 'alert-success' }} shadow-sm">
    <strong>{{ $analisis['global']['es_anomalia'] ? 'Anomalía global detectada' : 'Ejecución dentro de lo esperado' }}.</strong>
    {{ $analisis['global']['motivo'] }}.
    <span class="small d-block mt-1">
      Tasa actual: {{ $analisis['global']['tasa_fallos_actual'] }}% ·
      Media histórica: {{ $analisis['global']['media_historica'] }}% ·
      σ: {{ $analisis['global']['desviacion'] ?? 'n/d' }} ·
      Límite (μ+2σ): {{ $analisis['global']['limite'] }}%
    </span>
  </div>

  <div class="row g-4">
    <div class="col-lg-5">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white fw-semibold">Gráfica 1 · Distribución por estado</div>
        <div class="card-body">
          {!! $graficaEstados !!}
          <div class="alert alert-light border mt-3 mb-0 small">{{ $explicacionGraf[1]['explicacion'] }}</div>
        </div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white fw-semibold">Gráfica 2 · Duración por caso (outliers en rojo)</div>
        <div class="card-body">
          {!! $graficaDuraciones !!}
          <div class="alert alert-light border mt-3 mb-0 small">{{ $explicacionGraf[2]['explicacion'] }}</div>
        </div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm mt-4">
    <div class="card-header bg-white fw-semibold">Detalle del análisis por caso</div>
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Caso</th>
            <th>Nombre</th>
            <th class="text-center">Estado</th>
            <th class="text-center">Duración</th>
            <th class="text-center">Media hist.</th>
            <th class="text-center">σ hist.</th>
            <th class="text-center">z-score</th>
            <th>Motivo de la anomalía</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($analisis['casos'] as $casoId => $c)
            <tr class="{{ $c['es_anomalia'] ? 'table-danger' : '' }}">
              <td class="fw-semibold">{{ $casoId }}</td>
              <td class="small">{{ $c['nombre'] }}</td>
              <td class="text-center">
                <span class="badge bg-{{ $c['estado'] === 'PASS' ? 'success' : ($c['estado'] === 'FAIL' ? 'danger' : 'secondary') }}">{{ $c['estado'] }}</span>
              </td>
              <td class="text-center">{{ $c['duracion_ms'] }} ms</td>
              <td class="text-center text-muted">{{ $c['media_ms'] ?? 'n/d' }}</td>
              <td class="text-center text-muted">{{ $c['std_ms'] ?? 'n/d' }}</td>
              <td class="text-center">{{ $c['z'] ?? 'n/d' }}</td>
              <td class="small">
                @if ($c['es_anomalia'])
                  <ul class="mb-0 ps-3">
                    @foreach ($c['motivos'] as $m)<li>{{ $m }}</li>@endforeach
                  </ul>
                @else
                  <span class="text-muted">Sin desviación significativa</span>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>

  <div class="row g-4 mt-1">
    <div class="col-lg-7">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white fw-semibold">Algoritmo aplicado a esta ejecución</div>
        <div class="card-body">
          <p class="mb-2"><strong>{{ $algoritmo['titulo'] }}</strong></p>
          <ul class="small mb-0 ps-3">
            @foreach ($algoritmo['parrafos'] as $p)<li class="mb-2">{{ $p }}</li>@endforeach
          </ul>
          <div class="border rounded p-2 mt-3 small bg-light">
            Ventana base: <strong>{{ $analisis['resumen']['ventana_base'] }} ejecuciones previas</strong> ·
            Casos analizados: <strong>{{ $analisis['resumen']['casos_analizados'] }}</strong> ·
            Anómalos: <strong>{{ $analisis['resumen']['casos_anomalos'] }}</strong>
            ({{ $analisis['resumen']['pct_casos_anomalos'] }}%)
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white fw-semibold">
          Validación del análisis
          <span class="badge bg-{{ $validacion['ok'] ? 'success' : 'warning text-dark' }} ms-1">
            {{ $validacion['aprobados'] }}/{{ $validacion['total'] }} comprobaciones
          </span>
        </div>
        <div class="card-body">
          <ul class="list-unstyled small mb-0">
            @foreach ($validacion['checks'] as $chk)
              <li class="d-flex gap-2 mb-2">
                <span class="{{ $chk['ok'] ? 'text-success' : 'text-danger' }}">{{ $chk['ok'] ? '✔' : '✖' }}</span>
                <span>
                  <strong>{{ $chk['nombre'] }}</strong><br>
                  <span class="text-muted">{{ $chk['detalle'] }}</span>
                </span>
              </li>
            @endforeach
          </ul>
        </div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm mt-4">
    <div class="card-header bg-white fw-semibold">Comparar esta ejecución con otra de la base de datos</div>
    <div class="card-body">
      <form method="GET" action="{{ route('qa.anomalias.comparar') }}" class="row g-2 align-items-end">
        <input type="hidden" name="a" value="{{ $ejecucion->id }}">
        <div class="col-md-8">
          <label class="form-label small text-muted mb-1">Ejecución con la que comparar</label>
          <select name="b" class="form-select form-select-sm" required>
            @foreach ($otras as $o)
              <option value="{{ $o->id }}">#{{ $o->id }} · {{ $o->suite_label }} · {{ number_format($o->pct_exito, 1) }}% éxito · {{ $o->inicio }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4">
          <button class="btn btn-primary btn-sm w-100" @disabled($otras->isEmpty())>Comparar ejecuciones</button>
        </div>
      </form>
      @if ($otras->isEmpty())
        <p class="text-muted small mb-0 mt-2">Necesitas al menos dos ejecuciones registradas para comparar.</p>
      @endif
    </div>
  </div>

</div>
@endsection
