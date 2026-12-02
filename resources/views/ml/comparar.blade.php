@extends('layouts.app')

@section('title', 'ML · Comparativa de resultados')

@section('content')
<div class="container-fluid py-3">

  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
      <h3 class="mb-1"><i class="bi bi-arrow-left-right"></i> Comparar resultados</h3>
      <p class="text-muted mb-0">Elige otro resultado de la base de datos y compara las gráficas de ambos.</p>
    </div>
    <a href="{{ route('ml.index') }}" class="btn btn-outline-secondary btn-sm">Volver</a>
  </div>

  <div class="card shadow-sm mb-4">
    <div class="card-body">
      <form method="GET" action="{{ route('ml.comparar') }}" class="row g-2 align-items-end">
        <input type="hidden" name="a" value="{{ $a['resultado_id'] }}">
        <div class="col-md-7">
          <label class="form-label small text-muted mb-1">Comparar con otro resultado</label>
          <select name="b" class="form-select form-select-sm" onchange="this.form.submit()">
            @foreach ($registros as $r)
              @continue((int) $r['resultado_id'] === (int) $a['resultado_id'])
              <option value="{{ $r['resultado_id'] }}" @selected((int) $r['resultado_id'] === (int) $b['resultado_id'])>
                #{{ $r['resultado_id'] }} · {{ $r['examen'] }} · {{ $r['resultado_texto'] }}
                {{ !empty($r['es_anomalia']) ? '(anomalía)' : '' }}
              </option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <button class="btn btn-primary btn-sm w-100">Comparar</button>
        </div>
      </form>
    </div>
  </div>

  <div class="row g-3">
    @foreach ([['titulo' => 'Resultado A', 'r' => $a, 'grafico' => $graficoA], ['titulo' => 'Resultado B', 'r' => $b, 'grafico' => $graficoB]] as $item)
      @php $r = $item['r']; @endphp
      <div class="col-lg-6">
        <div class="card shadow-sm h-100">
          <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">{{ $item['titulo'] }} · #{{ $r['resultado_id'] }}</span>
            @if (($r['origen'] ?? '') === 'modelo')
              <span class="badge bg-danger">Anomalía ML</span>
            @elseif (($r['origen'] ?? '') === 'regla')
              <span class="badge bg-warning text-dark">Fuera de rango</span>
            @else
              <span class="badge bg-success">Normal</span>
            @endif
          </div>
          <div class="card-body">
            <div class="small text-muted mb-2">
              {{ $r['examen'] }} · {{ $r['edad'] ?? '—' }} años · {{ $r['sexo'] ?: '—' }}
            </div>
            {!! $item['grafico'] !!}
          </div>
        </div>
      </div>
    @endforeach
  </div>

  @unless ($mismoExamen)
    <div class="alert alert-info small mt-3 mb-0">
      Los dos resultados son de exámenes distintos, por eso cada gráfica usa su propio rango de referencia.
    </div>
  @endunless

</div>
@endsection
