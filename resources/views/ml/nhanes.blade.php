@extends('layouts.app')

@section('title', 'Demostración de machine learning')
@section('top_title', 'Demostración con NHANES')

@section('content')
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h5">Evaluar un perfil hepático de prueba</h2>
        <p class="text-muted">Usa valores de ejemplo. La evaluación académica usa perfiles de NHANES 2017–marzo de 2020.</p>
        @if(!$disponible)
            <p class="alert alert-warning">Los modelos aún no están preparados. Consulta la sección NHANES del README del proyecto.</p>
        @endif
        <form method="POST" action="{{ route('ml.nhanes.evaluar') }}">
            @csrf
            <div class="row g-3">
                @foreach($campos as $campo => $etiqueta)
                    <div class="col-md-4">
                        <label for="{{ $campo }}" class="form-label">{{ $etiqueta }}</label>
                        <input type="number" min="0" max="1000000" step="any" required class="form-control"
                               id="{{ $campo }}" name="{{ $campo }}"
                               value="{{ old($campo, $perfil[$campo] ?? ['alt_u_l' => 24, 'ast_u_l' => 26, 'bilirrubina_total_mg_dl' => 0.7][$campo]) }}">
                    </div>
                @endforeach
            </div>
            <button class="btn btn-primary mt-3" @disabled(!$disponible)>Evaluar ambos modelos</button>
        </form>
    </div>
</div>

@isset($evaluacion)
    @php($metricas = $evaluacion['metricas'])
    <div class="row g-4">
        <section class="col-lg-6">
            <div class="card shadow-sm h-100"><div class="card-body">
                <h2 class="h5">Resultados inusuales</h2>
                <p class="small text-muted">Isolation Forest compara cada valor con {{ $metricas['perfiles_referencia'] }} perfiles de referencia de NHANES.</p>
                <table class="table align-middle">
                    <thead><tr><th>Medición</th><th>Resultado</th><th>Marcados en prueba</th></tr></thead>
                    <tbody>
                    @foreach($campos as $campo => $etiqueta)
                        <tr>
                            <th scope="row">{{ $etiqueta }}</th>
                            <td>{{ $evaluacion['alertas'][$campo] ? 'Inusual' : 'Sin alerta' }}</td>
                            <td>{{ $metricas['marcados_por_variable'][$campo] }} de {{ $metricas['perfiles_prueba_anomalias'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div></div>
        </section>
        <section class="col-lg-6">
            <div class="card shadow-sm h-100"><div class="card-body">
                <h2 class="h5">Tamizaje experimental de hepatitis C</h2>
                <p class="fs-4 mb-2">{{ number_format($evaluacion['puntaje'], 3, ',', '') }} / 1</p>
                <p class="text-muted">Puntaje del clasificador en una cohorte con prueba de ARN. El análisis es transversal y de uso académico.</p>
                <dl class="row mb-0">
                    <dt class="col-7">Perfiles de prueba</dt><dd class="col-5">{{ $metricas['perfiles_prueba_vhc'] }} ({{ $metricas['positivos_prueba'] }} positivos)</dd>
                    <dt class="col-7">ROC-AUC</dt><dd class="col-5">{{ number_format($metricas['roc_auc'], 3, ',', '') }}</dd>
                    <dt class="col-7">Precisión promedio</dt><dd class="col-5">{{ number_format($metricas['precision_promedio'], 3, ',', '') }}</dd>
                    <dt class="col-7">Sensibilidad a 0,5</dt><dd class="col-5">{{ number_format(100 * $metricas['sensibilidad'], 1, ',', '') }}%</dd>
                    <dt class="col-7">Especificidad a 0,5</dt><dd class="col-5">{{ number_format(100 * $metricas['especificidad'], 1, ',', '') }}%</dd>
                </dl>
            </div></div>
        </section>
    </div>
@endisset
@endsection
