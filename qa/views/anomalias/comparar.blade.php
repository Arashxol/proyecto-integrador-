@extends('layouts.app')

@section('title', 'Comparativa de ejecuciones QA')

@section('content')
<div class="container-fluid py-3">

  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h3 class="mb-1">Comparativa de ejecuciones</h3>
      <p class="text-muted mb-0" style="max-width:820px">
        Contrasta dos ejecuciones almacenadas en la base de datos para ver qué casos cambiaron de estado
        y cuánto varió su rendimiento.
      </p>
    </div>
    <a href="{{ route('qa.anomalias') }}" class="btn btn-outline-secondary btn-sm">Volver</a>
  </div>

  <div class="card shadow-sm mb-4">
    <div class="card-body">
      <form method="GET" action="{{ route('qa.anomalias.comparar') }}" class="row g-2 align-items-end">
        <div class="col-md-5">
          <label class="form-label small text-muted mb-1">Ejecución A (actual)</label>
          <select name="a" class="form-select form-select-sm">
            @foreach ($ejecuciones as $e)
              <option value="{{ $e->id }}" @selected($a && $a->id === $e->id)>#{{ $e->id }} · {{ $e->suite_label }} · {{ number_format($e->pct_exito, 1) }}%</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label small text-muted mb-1">Ejecución B (referencia)</label>
          <select name="b" class="form-select form-select-sm">
            @foreach ($ejecuciones as $e)
              <option value="{{ $e->id }}" @selected($b && $b->id === $e->id)>#{{ $e->id }} · {{ $e->suite_label }} · {{ number_format($e->pct_exito, 1) }}%</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <button class="btn btn-primary btn-sm w-100">Comparar</button>
        </div>
      </form>
    </div>
  </div>

  @if (!$a || !$b || !$comparacion)
    <div class="alert alert-info">Necesitas al menos dos ejecuciones registradas para generar la comparativa.</div>
  @else

    <div class="row g-3 mb-4">
      <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body">
        <div class="text-muted small text-uppercase">Δ % éxito (A − B)</div>
        <div class="fs-3 fw-bold {{ $comparacion['delta_pct'] >= 0 ? 'text-success' : 'text-danger' }}">
          {{ $comparacion['delta_pct'] > 0 ? '+' : '' }}{{ number_format($comparacion['delta_pct'], 2) }}%
        </div>
      </div></div></div>
      <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body">
        <div class="text-muted small text-uppercase">Δ PASS (A − B)</div>
        <div class="fs-3 fw-bold {{ $comparacion['delta_pass'] >= 0 ? 'text-success' : 'text-danger' }}">
          {{ $comparacion['delta_pass'] > 0 ? '+' : '' }}{{ $comparacion['delta_pass'] }}
        </div>
      </div></div></div>
      <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body">
        <div class="text-muted small text-uppercase">Casos que cambiaron de estado</div>
        <div class="fs-3 fw-bold">{{ $comparacion['casos_cambiados'] }}</div>
      </div></div></div>
    </div>

    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card shadow-sm h-100">
          <div class="card-header bg-white fw-semibold">Gráfica comparativa de estados</div>
          <div class="card-body">
            {!! $graficaComp !!}
            <div class="alert alert-light border mt-3 mb-0 small">{{ $explicacionGraf[3]['explicacion'] }}</div>
          </div>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="card shadow-sm h-100">
          <div class="card-header bg-white fw-semibold">Lectura de la comparativa</div>
          <div class="card-body small">
            <table class="table table-sm mb-2">
              <thead class="table-light"><tr><th>Métrica</th><th class="text-end">A (#{{ $a->id }})</th><th class="text-end">B (#{{ $b->id }})</th></tr></thead>
              <tbody>
                <tr><td>Suite</td><td class="text-end">{{ $a->suite_label }}</td><td class="text-end">{{ $b->suite_label }}</td></tr>
                <tr><td>PASS</td><td class="text-end">{{ $a->pass }}</td><td class="text-end">{{ $b->pass }}</td></tr>
                <tr><td>FAIL</td><td class="text-end">{{ $a->fail }}</td><td class="text-end">{{ $b->fail }}</td></tr>
                <tr><td>% éxito</td><td class="text-end">{{ number_format($a->pct_exito, 1) }}%</td><td class="text-end">{{ number_format($b->pct_exito, 1) }}%</td></tr>
                <tr><td>Duración</td><td class="text-end">{{ $a->duracion }} s</td><td class="text-end">{{ $b->duracion }} s</td></tr>
              </tbody>
            </table>
            <p class="mb-1"><strong>Interpretación:</strong></p>
            <ul class="ps-3 mb-0">
              <li>Δ PASS positivo indica mejora; negativo, regresión.</li>
              <li>Los casos con cambio PASS → FAIL se consideran regresiones funcionales y coinciden con las anomalías marcadas en el análisis de la ejecución.</li>
              <li>Un Δ duración alto en un caso concreto se cruza con el z-score del detalle para confirmar si es un outlier real.</li>
            </ul>
          </div>
        </div>
      </div>
    </div>

    <div class="card shadow-sm mt-4">
      <div class="card-header bg-white fw-semibold">Diferencias caso a caso</div>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Caso</th>
              <th>Nombre</th>
              <th class="text-center">A (#{{ $a->id }})</th>
              <th class="text-center">B (#{{ $b->id }})</th>
              <th class="text-center">Δ duración</th>
              <th class="text-center">Cambio</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($comparacion['filas'] as $f)
              <tr class="{{ $f['cambio'] ? 'table-warning' : '' }}">
                <td class="fw-semibold">{{ $f['caso_id'] }}</td>
                <td class="small">{{ $f['nombre'] }}</td>
                <td class="text-center">
                  <span class="badge bg-{{ $f['estado_a'] === 'PASS' ? 'success' : ($f['estado_a'] === 'FAIL' ? 'danger' : 'secondary') }}">{{ $f['estado_a'] }}</span>
                  <div class="text-muted small">{{ $f['ms_a'] !== null ? $f['ms_a'] . ' ms' : '—' }}</div>
                </td>
                <td class="text-center">
                  <span class="badge bg-{{ $f['estado_b'] === 'PASS' ? 'success' : ($f['estado_b'] === 'FAIL' ? 'danger' : 'secondary') }}">{{ $f['estado_b'] }}</span>
                  <div class="text-muted small">{{ $f['ms_b'] !== null ? $f['ms_b'] . ' ms' : '—' }}</div>
                </td>
                <td class="text-center {{ $f['delta_ms'] !== null && abs($f['delta_ms']) > 200 ? 'text-danger fw-semibold' : 'text-muted' }}">
                  {{ $f['delta_ms'] !== null ? (($f['delta_ms'] > 0 ? '+' : '') . $f['delta_ms'] . ' ms') : '—' }}
                </td>
                <td class="text-center">
                  @if ($f['cambio'])
                    <span class="badge bg-warning text-dark">{{ $f['estado_b'] }} → {{ $f['estado_a'] }}</span>
                  @else
                    <span class="text-muted small">Sin cambio</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>

    <div class="row g-4 mt-1">
      <div class="col-lg-6">
        <div class="card shadow-sm h-100">
          <div class="card-header bg-white fw-semibold">Algoritmo y criterios de comparación</div>
          <div class="card-body">
            <ul class="small ps-3 mb-0">
              <li>Cada caso se empareja por su identificador (<code>caso_id</code>) en ambas ejecuciones.</li>
              <li>Se calcula Δ duración = duración A − duración B; valores mayores a 200 ms se resaltan como posible degradación.</li>
              <li>Un cambio de estado PASS/FAIL indica regresión o corrección respecto a la referencia.</li>
              <li>La comparación es descriptiva; la significancia estadística se determina con el z-score del análisis individual.</li>
            </ul>
          </div>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="card shadow-sm h-100">
          <div class="card-header bg-white fw-semibold">Cómo se validó</div>
          <div class="card-body small">
            <ul class="ps-3 mb-0">
              <li>El análisis se repite con una implementación alternativa (cálculo directo de varianza y desviación) y debe coincidir en el número de anomalías.</li>
              <li>Se verifica que existan datos suficientes: al menos 2 ejecuciones previas de la misma suite como línea base.</li>
              <li>Se comprueba la coherencia de los totales: PASS + FAIL + SKIPPED + NOT RUN = total de casos.</li>
              <li>Las comparativas se validan contra los registros de <code>qa_ejecuciones</code> y <code>qa_resultados</code>, que persisten cada ejecución real del módulo QA.</li>
            </ul>
          </div>
        </div>
      </div>
    </div>

  @endif

</div>
@endsection
