@extends('layouts.app')
@section('title', 'Registro de paciente - DIALAB')
@section('top_title', 'Registrar paciente')
@section('top_subtitle', 'Admisión y generación de órdenes')

@section('content')
@php
    $seleccionados = collect(old('examenes', []))->filter(fn ($id) => is_scalar($id))->map(fn ($id) => (string) $id);
    $cantidadDisponible = $categorias->sum(fn ($analisis) => $analisis->count());
    $puedeConsultarCi = in_array(auth()->user()->rol, ['Administrador', 'Recepcionista'], true);
@endphp

<form action="{{ route('pacientes.guardar') }}" method="POST" id="formPaciente">
    @csrf
    <section class="card shadow-sm mb-4" aria-labelledby="datos-paciente">
        <div class="card-body p-3 p-md-4">
            <h2 class="h5 mb-3" id="datos-paciente"><i class="bi bi-person me-1" aria-hidden="true"></i> Datos del paciente</h2>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="nombre" class="form-label">Nombre completo *</label>
                    <input id="nombre" name="nombre_completo" class="form-control" value="{{ old('nombre_completo') }}" required>
                </div>
                <div class="col-12 col-md-6">
                    <label for="ciInput" class="form-label">CI *</label>
                    <input id="ciInput" name="ci" class="form-control" value="{{ old('ci') }}" required
                        @if($puedeConsultarCi) data-check-base="{{ url('/pacientes/check') }}" aria-describedby="ciFeedback" @endif>
                    @if($puedeConsultarCi)
                        <div id="ciFeedback" class="form-text" role="status"></div>
                    @endif
                </div>
                <div class="col-6 col-md-3">
                    <label for="edad" class="form-label">Edad *</label>
                    <input id="edad" type="number" name="edad" class="form-control" value="{{ old('edad') }}" min="0" required>
                </div>
                <div class="col-6 col-md-3">
                    <label for="sexo" class="form-label">Sexo *</label>
                    <select id="sexo" name="sexo" class="form-select" required>
                        <option value="Masculino" @selected(old('sexo') === 'Masculino')>Masculino</option>
                        <option value="Femenino" @selected(old('sexo') === 'Femenino')>Femenino</option>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label for="email" class="form-label">Correo electrónico</label>
                    <input id="email" type="email" name="email" class="form-control" value="{{ old('email') }}">
                </div>
                <div class="col-12 col-md-6">
                    <label for="telefono" class="form-label">Teléfono</label>
                    <input id="telefono" type="tel" name="telefono" class="form-control" value="{{ old('telefono') }}">
                </div>
                <div class="col-12 col-md-6">
                    <label for="direccion" class="form-label">Dirección</label>
                    <input id="direccion" name="direccion" class="form-control" value="{{ old('direccion') }}">
                </div>
            </div>
        </div>
    </section>

    <section class="card shadow-sm mb-4" aria-labelledby="catalogo-analisis">
        <div class="card-body p-3 p-md-4">
            <header class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-1" id="catalogo-analisis"><i class="bi bi-list-check me-1" aria-hidden="true"></i> Análisis requeridos</h2>
                    <p class="text-muted mb-0">{{ $cantidadDisponible }} análisis disponibles</p>
                </div>
                <span class="badge text-bg-primary" id="contador" role="status">0 seleccionados</span>
            </header>

            <div class="d-grid gap-2">
                @forelse($categorias as $categoria => $analisis)
                    <details class="exam-category" open>
                        <summary>{{ $categoria ?: 'Sin categoría' }} <span class="text-muted fw-normal">({{ $analisis->count() }})</span></summary>
                        <div class="exam-options">
                            @foreach($analisis as $examen)
                                <label class="exam-option">
                                    <input type="checkbox" name="examenes[]" value="{{ $examen->id }}" data-precio="{{ $examen->precio }}"
                                        @checked($seleccionados->containsStrict((string) $examen->id))>
                                    <span class="exam-option-name">{{ $examen->nombre }}</span>
                                    <span class="exam-option-price">Bs. {{ number_format((float) $examen->precio, 2, ',', '.') }}</span>
                                </label>
                            @endforeach
                        </div>
                    </details>
                @empty
                    <p class="alert alert-warning mb-0">No hay análisis activos en el catálogo.</p>
                @endforelse
            </div>
        </div>
    </section>

    <div class="card shadow-sm">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div><strong>Total estimado</strong> <output class="ms-2 fw-bold text-primary" id="totalPrecio">Bs. 0,00</output></div>
            <button type="submit" class="btn btn-primary" @disabled($cantidadDisponible === 0)>Registrar paciente y generar orden</button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('formPaciente');
    const contador = document.getElementById('contador');
    const total = document.getElementById('totalPrecio');
    const moneda = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function actualizarTotal() {
        const seleccionados = Array.from(form.querySelectorAll('input[name="examenes[]"]:checked'));
        const importe = seleccionados.reduce((suma, casilla) => suma + Number(casilla.dataset.precio), 0);
        contador.textContent = seleccionados.length + (seleccionados.length === 1 ? ' seleccionado' : ' seleccionados');
        total.value = 'Bs. ' + moneda.format(importe);
    }

    form.addEventListener('change', event => {
        if (event.target.name === 'examenes[]') actualizarTotal();
    });
    actualizarTotal();

    const ci = document.getElementById('ciInput');
    const feedback = document.getElementById('ciFeedback');
    if (!ci.dataset.checkBase || !feedback) return;

    ci.addEventListener('input', () => { feedback.textContent = ''; });
    ci.addEventListener('blur', async () => {
        const valor = ci.value.trim();
        if (valor.length < 4) return;

        try {
            const respuesta = await fetch(ci.dataset.checkBase + '/' + encodeURIComponent(valor), {
                headers: { Accept: 'application/json' },
            });
            if (!respuesta.ok) return;
            const datos = await respuesta.json();
            if (ci.value.trim() !== valor) return;

            feedback.classList.toggle('text-warning', datos.existe);
            feedback.textContent = datos.existe
                ? datos.paciente.nombre_completo + ' ya está registrado. Se reutilizará su ficha.'
                : 'CI disponible.';
        } catch {
            if (ci.value.trim() === valor) feedback.textContent = 'No se pudo consultar el CI.';
        }
    });
})();
</script>
@endpush
