@extends('layouts.app')

@section('title', 'Anomalías de ejecuciones QA')

@section('content')
<div class="container-fluid py-3">

  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h3 class="mb-1">Anomalías de ejecuciones QA</h3>
      <p class="text-muted mb-0" style="max-width:820px">
        Análisis estadístico de las ejecuciones del módulo QA. Cada ejecución se compara con su
        histórico para detectar duraciones atípicas (z-score), regresiones funcionales y desviaciones
        en la tasa de fallos.
      </p>
    </div>
    <div class="d-flex gap-2">
      <a href="{{ route('qa.index') }}" class="btn btn-outline-secondary btn-sm">Volver a QA</a>
      <a href="{{ route('qa.anomalias.comparar') }}" class="btn btn-primary btn-sm">Comparar ejecuciones</a>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-4">
      <div class="card shadow-sm h-100"><div class="card-body">
        <div class="text-muted small text-uppercase">Ejecuciones registradas</div>
        <div class="fs-2 fw-bold">{{ $totalEjecuciones }}</div>
      </div></div>
    </div>
    <div class="col-6 col-lg-4">
      <div class="card shadow-sm h-100"><div class="card-body">
        <div class="text-muted small text-uppercase">Promedio de éxito</div>
        <div class="fs-2 fw-bold">{{ number_format($promedioExito, 1) }}%</div>
      </div></div>
    </div>
    <div class="col-12 col-lg-4">
      <div class="card shadow-sm h-100"><div class="card-body">
        <div class="text-muted small text-uppercase">Anomalías globales (últimas 12)</div>
        <div class="fs-2 fw-bold {{ $anomaliasGlobales ? 'text-danger' : 'text-success' }}">
          {{ $anomaliasGlobales }}
        </div>
      </div></div>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white fw-semibold">Gráfica 1 · Tendencia del % de éxito</div>
        <div class="card-body">
          {!! $graficaTendencia !!}
          <div class="alert alert-light border mt-3 mb-0 small">
            <strong>Cómo leerla:</strong> {{ $explicacionGraf[0]['explicacion'] }}
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white fw-semibold">Algoritmo utilizado</div>
        <div class="card-body">
          <p class="mb-2"><strong>{{ $algoritmo['titulo'] }}</strong></p>
          <ul class="small mb-0 ps-3">
            @foreach ($algoritmo['parrafos'] as $p)
              <li class="mb-2">{{ $p }}</li>
            @endforeach
          </ul>
          <div class="alert alert-secondary mt-3 mb-0 small">
            <strong>Variante offline:</strong> el módulo
            <code>python_busqueda/deteccion_anomalias_ml.py</code> implementa la detección con
            Isolation Forest y sus propias gráficas, validación y comparativa de resultados.
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm mt-4">
    <div class="card-header bg-white fw-semibold">Ejecuciones disponibles</div>
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Suite</th>
            <th>Tipo</th>
            <th class="text-center">PASS</th>
            <th class="text-center">FAIL</th>
            <th class="text-center">Éxito</th>
            <th class="text-center">Duración</th>
            <th class="text-center">Estado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($ejecuciones as $e)
            <tr>
              <td class="fw-semibold">#{{ $e->id }}</td>
              <td>{{ $e->suite_label }}</td>
              <td class="text-muted small">{{ $e->tipo }}</td>
              <td class="text-center text-success fw-semibold">{{ $e->pass }}</td>
              <td class="text-center {{ $e->fail ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $e->fail }}</td>
              <td class="text-center">{{ number_format($e->pct_exito, 1) }}%</td>
              <td class="text-center text-muted small">{{ $e->duracion }} s</td>
              <td class="text-center">
                @if (!empty($anomaliaPorId[$e->id]))
                  <span class="badge bg-danger">Anomalía global</span>
                @else
                  <span class="badge bg-success">Normal</span>
                @endif
              </td>
              <td class="text-end">
                <a href="{{ route('qa.anomalias.detalle', $e->id) }}" class="btn btn-outline-primary btn-sm">Ver análisis</a>
              </td>
            </tr>
          @empty
            <tr><td colspan="9" class="text-center text-muted py-4">Aún no hay ejecuciones registradas. Ejecuta una suite en <a href="{{ route('qa.index') }}">QA</a>.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <div class="card shadow-sm mt-4">
    <div class="card-header bg-white fw-semibold">Explicación de las gráficas</div>
    <div class="card-body">
      <div class="row g-3">
        @foreach ($explicacionGraf as $g)
          <div class="col-md-6">
            <div class="border rounded p-3 h-100">
              <div class="fw-semibold mb-1">{{ $g['titulo'] }}</div>
              <div class="small text-muted">{{ $g['explicacion'] }}</div>
            </div>
          </div>
        @endforeach
      </div>
    </div>
  </div>

</div>
@endsection
