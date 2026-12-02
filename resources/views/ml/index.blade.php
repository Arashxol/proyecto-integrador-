@extends('layouts.app')

@section('title', 'ML · Detección de anomalías')

@section('content')
<div class="container-fluid py-3">

  <meta name="csrf-token" content="{{ csrf_token() }}">

  <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
    <div>
      <h3 class="mb-1"><i class="bi bi-robot"></i> Detección de anomalías con Machine Learning</h3>
      <p class="text-muted mb-0">Modelo Isolation Forest sobre los resultados validados de la base de datos.</p>
    </div>
    <div class="text-end">
      <button id="btnML" type="button" class="btn btn-primary" onclick="ejecutarML()">
        <i class="bi bi-play-fill"></i> {{ $reporte ? 'Regenerar análisis' : 'Ejecutar análisis ML' }}
      </button>
      <div id="estadoML" class="small text-muted mt-1">
        @if ($generado) Última ejecución: {{ $generado }} @else Sin ejecutar @endif
      </div>
    </div>
  </div>

  <div id="alertaML" class="alert d-none" role="alert"></div>

  @unless ($reporte)
    <div class="card shadow-sm">
      <div class="card-body text-center py-5">
        <div class="fs-1 text-primary mb-2"><i class="bi bi-diagram-3"></i></div>
        <h5>Todavía no hay resultados del modelo</h5>
        <p class="text-muted mb-0">Pulsa <strong>Ejecutar análisis ML</strong> para generar las gráficas.</p>
      </div>
    </div>
  @else

    @php
      $resumen = $reporte['resumen'] ?? [];
      $graficas = $reporte['graficas'] ?? [];
      $registros = $reporte['registros'] ?? [];
      $fuente = $reporte['fuente'] ?? [];
      $destacado = collect($registros)->firstWhere('origen', 'modelo') ?: ($registros[0] ?? null);
    @endphp

    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-2">
        <div class="card shadow-sm h-100"><div class="card-body py-2">
          <div class="text-muted small text-uppercase">Registros</div>
          <div class="fs-4 fw-bold">{{ $resumen['registros_analizados'] ?? 0 }}</div>
        </div></div>
      </div>
      <div class="col-6 col-lg-2">
        <div class="card shadow-sm h-100"><div class="card-body py-2">
          <div class="text-muted small text-uppercase">Anomalías</div>
          <div class="fs-4 fw-bold {{ ($resumen['anomalias'] ?? 0) ? 'text-danger' : 'text-success' }}">{{ $resumen['anomalias'] ?? 0 }}</div>
          <div class="text-muted" style="font-size:.72rem">{{ $resumen['anomalias_modelo'] ?? 0 }} modelo · {{ $resumen['anomalias_regla'] ?? 0 }} regla</div>
        </div></div>
      </div>
      <div class="col-6 col-lg-2">
        <div class="card shadow-sm h-100"><div class="card-body py-2">
          <div class="text-muted small text-uppercase">Tasa</div>
          <div class="fs-4 fw-bold">{{ number_format($resumen['tasa_anomalias_pct'] ?? 0, 2) }}%</div>
        </div></div>
      </div>
      <div class="col-6 col-lg-2">
        <div class="card shadow-sm h-100"><div class="card-body py-2">
          <div class="text-muted small text-uppercase">Score umbral</div>
          <div class="fs-5 fw-bold">{{ $resumen['umbral_score'] ?? '—' }}</div>
        </div></div>
      </div>
      <div class="col-12 col-lg-4">
        <div class="card shadow-sm h-100"><div class="card-body py-2">
          <div class="text-muted small text-uppercase">Fuente</div>
          <div class="small">MySQL {{ $fuente['host'] ?? '' }}:{{ $fuente['puerto'] ?? '' }} · <strong>{{ $fuente['base_datos'] ?? '' }}</strong><br>{{ $fuente['tabla'] ?? '' }}</div>
        </div></div>
      </div>
    </div>

    <!-- GRAFICAS -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-graph-up"></i> Gráficas y su explicación</div>
      <div class="card-body">
        <div class="row g-4">
          @foreach ($graficas as $g)
            @continue($g['archivo'] === 'ml_05_comparativa.png')
            @php
              $rutaImg = public_path('ml/' . $g['archivo']);
              $version = is_file($rutaImg) ? filemtime($rutaImg) : time();
            @endphp
            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="fw-semibold mb-2">{{ $g['titulo'] }}</div>
                @if (is_file($rutaImg))
                  <img src="{{ asset('ml/' . $g['archivo']) }}?v={{ $version }}" alt="{{ $g['titulo'] }}" class="img-fluid rounded border mb-2">
                @endif
                <div class="small text-muted">{{ $g['explicacion'] }}</div>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </div>

    <!-- COMPARAR CON OTRO RESULTADO -->
    @if ($destacado)
      <div class="card shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold"><i class="bi bi-arrow-left-right"></i> Comparar con otro resultado</div>
        <div class="card-body">
          <form method="GET" action="{{ route('ml.comparar') }}" class="row g-2 align-items-end">
            <input type="hidden" name="a" value="{{ $destacado['resultado_id'] }}">
            <div class="col-md-5">
              <label class="form-label small text-muted mb-1">Resultado A (seleccionado)</label>
              <input type="text" class="form-control form-control-sm" readonly
                     value="#{{ $destacado['resultado_id'] }} · {{ $destacado['examen'] }} · {{ $destacado['resultado_texto'] }}">
            </div>
            <div class="col-md-5">
              <label class="form-label small text-muted mb-1">Comparar con otro resultado</label>
              <select name="b" class="form-select form-select-sm">
                @foreach ($registros as $r)
                  @continue((int) $r['resultado_id'] === (int) $destacado['resultado_id'])
                  <option value="{{ $r['resultado_id'] }}">
                    #{{ $r['resultado_id'] }} · {{ $r['examen'] }} · {{ $r['resultado_texto'] }}
                    {{ !empty($r['es_anomalia']) ? '(anomalía)' : '' }}
                  </option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2">
              <button class="btn btn-primary btn-sm w-100">Comparar</button>
            </div>
          </form>
        </div>
      </div>
    @endif

    <!-- REGISTROS -->
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-table"></i> Resultados evaluados
        <div class="small text-muted mt-1">
          <span class="badge bg-danger">Anomalía ML</span> modelo ·
          <span class="badge bg-warning text-dark">Fuera de rango</span> regla clínica ·
          <span class="badge bg-success">Normal</span>
        </div>
      </div>
      <form method="GET" action="{{ route('ml.index') }}" class="card-body">
        <div class="row g-2 align-items-end">
          <div class="col-12 col-md-5">
            <label for="ml-buscar" class="form-label">Buscar resultado evaluado</label>
            <input id="ml-buscar" name="buscar" value="{{ $filtros['buscar'] ?? '' }}" class="form-control" placeholder="Examen o ID de resultado" maxlength="150">
          </div>
          <div class="col-12 col-md-4">
            <label for="ml-veredicto" class="form-label">Veredicto</label>
            <select id="ml-veredicto" name="veredicto" class="form-select">
              <option value="">Todos</option>
              @foreach(['modelo' => 'Anomalía ML', 'regla' => 'Fuera de rango', 'normal' => 'Normal'] as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected(($filtros['veredicto'] ?? '') === $valor)>{{ $etiqueta }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-12 col-md-3 d-flex gap-2">
            <button class="btn btn-primary">Filtrar</button>
            <a href="{{ route('ml.index') }}" class="btn btn-outline-secondary">Limpiar</a>
          </div>
        </div>
      </form>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>#</th>
              <th>Paciente</th>
              <th>Examen</th>
              <th class="text-center">Resultado</th>
              <th class="text-center">Referencia</th>
              <th class="text-center">Score</th>
              <th class="text-center">Veredicto</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            @forelse ($resultadosFiltrados as $r)
              <tr class="{{ ($r['origen'] ?? '') === 'modelo' ? 'table-danger' : (($r['origen'] ?? '') === 'regla' ? 'table-warning' : '') }}">
                <td class="fw-semibold">{{ $r['resultado_id'] }}</td>
                <td class="small">{{ $r['edad'] ?? '—' }} años · {{ $r['sexo'] ?: '—' }}</td>
                <td class="small">{{ $r['examen'] }}</td>
                <td class="text-center">{{ $r['resultado_texto'] }}</td>
                <td class="text-center small text-muted">{{ $r['rmin'] }} - {{ $r['rmax'] }}</td>
                <td class="text-center">{{ $r['score'] !== null ? number_format($r['score'], 4) : '—' }}</td>
                <td class="text-center">
                  @if (($r['origen'] ?? '') === 'modelo')
                    <span class="badge bg-danger">Anomalía ML</span>
                  @elseif (($r['origen'] ?? '') === 'regla')
                    <span class="badge bg-warning text-dark">Fuera de rango</span>
                  @else
                    <span class="badge bg-success">Normal</span>
                  @endif
                </td>
                <td class="text-end">
                  <a href="{{ route('ml.comparar', ['a' => $r['resultado_id']]) }}" class="btn btn-outline-secondary btn-sm">Comparar</a>
                </td>
              </tr>
            @empty
              <tr><td colspan="8" class="text-center text-muted py-4">No se encontraron resultados evaluados.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

  @endunless

</div>
@endsection

@push('scripts')
<script>
function ejecutarML() {
  const btn = document.getElementById('btnML');
  const estado = document.getElementById('estadoML');
  const alerta = document.getElementById('alertaML');

  btn.disabled = true;
  estado.textContent = 'Ejecutando modelo... (puede tardar unos segundos)';
  alerta.className = 'alert alert-info';

  fetch('{{ route('ml.ejecutar') }}', {
    method: 'POST',
    headers: {
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
      'Accept': 'application/json'
    }
  })
  .then(async res => {
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.exito) {
      throw new Error(data.mensaje || 'Error al ejecutar el modelo');
    }
    return data;
  })
  .then(data => {
    alerta.className = 'alert alert-success';
    alerta.textContent = data.mensaje || 'Análisis completado.';
    setTimeout(() => window.location.reload(), 1200);
  })
  .catch(err => {
    alerta.className = 'alert alert-danger';
    alerta.textContent = err.message;
    btn.disabled = false;
    estado.textContent = 'Error en la ejecución';
  });
}
</script>
@endpush
