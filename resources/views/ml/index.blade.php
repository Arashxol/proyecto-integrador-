@extends('layouts.app')

@section('title', 'ML · Hepatitis C')
@section('top_title', 'Clasificación de perfiles de hepatitis C')

@section('content')
<div class="row g-4">
    <section class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5">Evaluar un perfil de ejemplo</h2>
                <p class="text-muted">Introduce los valores en la escala original de <code>hcvdat0.csv</code>, incluida la columna BIL.</p>
                <form method="POST" action="{{ route('ml.evaluar') }}">
                    @csrf
                    @foreach($campos as $campo => $etiqueta)
                        <div class="mb-3">
                            <label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label>
                            <input class="form-control" name="{{ $campo }}" id="{{ $campo }}" type="number"
                                   min="0" max="1000000" step="any" required
                                   value="{{ old($campo, $perfil[$campo] ?? ['ALT' => 24, 'AST' => 26, 'BIL' => 12][$campo]) }}">
                        </div>
                    @endforeach
                    <button class="btn btn-primary" @disabled(!$modelo)>Clasificar perfil</button>
                </form>
                @unless($modelo)
                    <p class="alert alert-warning mt-3 mb-0">Genera el modelo con el comando de entrenamiento del README.</p>
                @endunless
                @isset($puntaje)
                    <div class="border rounded p-3 mt-3" role="status">
                        <h3 class="h6">Clase estimada</h3>
                        <p class="fw-semibold mb-1">{{ $grupoHcv ? 'Grupo hepatitis C de UCI' : 'Grupo donantes de sangre de UCI' }}</p>
                        <p class="mb-0 text-muted">Puntaje del modelo {{ number_format($puntaje, 3, ',', '') }} sobre 1</p>
                    </div>
                @endisset
            </div>
        </div>
    </section>
    <section class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5">Resultados en el conjunto de prueba</h2>
                <p class="text-muted">Regresión logística con clases ponderadas. El grupo hepatitis C reúne los casos de hepatitis, fibrosis y cirrosis del dataset.</p>
                @if($modelo)
                    <p>{{ $modelo['entrenamiento'] }} perfiles para entrenamiento y {{ $modelo['prueba'] }} para prueba estratificada. Se excluyeron {{ $modelo['sospechosos_excluidos'] }} donantes sospechosos y {{ $modelo['incompletos_excluidos'] }} perfiles incompletos.</p>
                    <dl class="row mb-3">
                        <dt class="col-7">ROC-AUC</dt><dd class="col-5">{{ number_format($modelo['roc_auc'], 3, ',', '') }}</dd>
                        <dt class="col-7">Sensibilidad a 0,5</dt><dd class="col-5">{{ number_format(100 * $modelo['sensibilidad'], 1, ',', '') }}%</dd>
                        <dt class="col-7">Especificidad a 0,5</dt><dd class="col-5">{{ number_format(100 * $modelo['especificidad'], 1, ',', '') }}%</dd>
                    </dl>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th scope="col">Categoría real</th><th scope="col">Perfiles</th><th scope="col">Clasificados en grupo hepatitis C</th></tr></thead>
                            <tbody>
                                @foreach($modelo['por_categoria'] as $fila)
                                    <tr>
                                        <th scope="row">{{ ['Blood Donor' => 'Donantes', 'Hepatitis' => 'Hepatitis', 'Fibrosis' => 'Fibrosis', 'Cirrhosis' => 'Cirrosis'][$fila['nombre']] }}</th>
                                        <td>{{ $fila['prueba'] }}</td>
                                        <td>{{ $fila['clasificados_como_caso'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="small text-muted mb-2">Evaluación académica con categorías transversales de UCI. El puntaje representa la separación de los grupos del dataset. La confirmación clínica usa pruebas específicas.</p>
                <a href="https://doi.org/10.24432/C5D612">HCV Data · UCI Machine Learning Repository</a>
            </div>
        </div>
    </section>
</div>
<section id="seguimiento-vhc" class="card shadow-sm mt-4">
    <div class="card-body">
        <h2 class="h5">Seguimiento de hepatitis C en DIALAB</h2>
        <p class="text-muted">Pruebas validadas de anti-VHC y ARN del VHC agrupadas por orden. «ARN pendiente» indica que la orden aún no cuenta con un resultado de ARN validado.</p>
        @if($seguimiento->isEmpty())
            <p class="mb-0">Todavía no hay pruebas de hepatitis C validadas para mostrar.</p>
        @else
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Paciente</th><th scope="col">Orden</th>
                            <th scope="col">Anti-VHC</th><th scope="col">ARN del VHC</th><th scope="col">Seguimiento</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($seguimiento as $fila)
                            <tr>
                                <td>{{ $fila['orden']->paciente->nombre_completo }}</td>
                                <td>{{ $fila['orden']->codigo_orden }}</td>
                                @foreach(['anti', 'arn'] as $tipo)
                                    <td>
                                        @forelse($fila[$tipo] as $muestra)
                                            <a class="d-block" href="{{ route('muestras.show', $muestra->id) }}">{{ $muestra->resultado->resultado }}</a>
                                        @empty
                                            <span class="text-muted">—</span>
                                        @endforelse
                                    </td>
                                @endforeach
                                <td>{{ $fila['estado'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $seguimiento->links() }}
        @endif
    </div>
</section>
@endsection
