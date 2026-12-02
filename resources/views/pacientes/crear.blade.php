@extends('layouts.app')
@section('title','Registro de Paciente - DIALAB')
@section('top_title','Registrar Paciente')
@section('top_subtitle','Admisión de pacientes y selección de análisis')
@section('content')
@if(session('success'))<div class="alert alert-success alert-dismissible fade show shadow-sm">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>@endif
@if($errors->any())<div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<form action="{{ route('pacientes.guardar') }}" method="POST" id="formPaciente">
@csrf
<div class="row g-4">
  <div class="col-12">
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-person"></i> Datos del Paciente</div>
      <div class="card-body">
        <div class="mb-2"><label class="form-label">Nombre Completo *</label><input type="text" name="nombre_completo" class="form-control" required></div>
        <div class="row">
          <div class="col-7 mb-2"><label class="form-label">CI *</label><input type="text" name="ci" id="ciInput" class="form-control" required onblur="checkCi(this.value)"><div id="ciFeedback" class="form-text"></div></div>
          <div class="col-2 mb-2"><label class="form-label">Edad *</label><input type="number" name="edad" class="form-control" required min="0"></div>
          <div class="col-3 mb-2"><label class="form-label">Sexo *</label><select name="sexo" class="form-select" required><option value="Masculino">M</option><option value="Femenino">F</option></select></div>
        </div>
        <div class="mb-2"><label class="form-label">Email</label><input type="email" name="email" class="form-control" placeholder="paciente@email.com"></div>
        <div class="mb-2"><label class="form-label">Teléfono</label><input type="text" name="telefono" class="form-control"></div>
        <div class="mb-2"><label class="form-label">Dirección</label><input type="text" name="direccion" class="form-control"></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-12">
    <div class="card shadow-sm mb-3">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-list-check"></i> Análisis Requeridos</span>
        <span class="badge bg-primary" id="contador">0 seleccionados</span>
      </div>
      <div class="card-body" style="max-height: 600px; overflow-y: auto;">
        @foreach(($categorias ?? []) as $categoria => $analisis)
        <div class="area-card card mb-2">
          <div class="card-header bg-light d-flex align-items-center" style="cursor:pointer;" onclick="toggleArea(this)">
            <i class="bi bi-chevron-right me-2"></i>
            <strong>{{ $categoria }}</strong>
            <span class="badge bg-secondary ms-auto">{{ count($analisis) }}</span>
          </div>
          <div class="area-body" style="display: none;">
            <ul class="mb-0 py-2 px-4">
              @foreach($analisis as $a)
              <li class="d-flex align-items-center py-1">
                <input type="checkbox" name="examenes[]" value="{{ $a->id }}" id="ex{{ $a->id }}" class="form-check-input me-2">
                <label for="ex{{ $a->id }}" class="flex-grow-1 mb-0" style="cursor:pointer;">{{ $a->nombre }}</label>
                <span class="badge bg-success ms-2">Bs. {{ $a->precio }}</span>
              </li>
              @endforeach
            </ul>
          </div>
        </div>
        @endforeach
      </div>
    </div>
    <div class="card shadow-sm border-success mb-3">
      <div class="card-body d-flex justify-content-between align-items-center">
        <div><strong>Total estimado:</strong> <span class="badge bg-success fs-6" id="totalPrecio">Bs. 0.00</span></div>
        <button type="submit" class="btn btn-success btn-lg"><i class="bi bi-check2-circle"></i> Registrar Paciente y Generar Orden</button>
      </div>
    </div>
  </div>
</div>
</form>

<div id="ciAlert" class="alert alert-warning alert-dismissible fade show d-none position-fixed" style="top: 80px; right: 20px; z-index: 1050; max-width: 350px;">
  <strong>⚠️ CI Existente:</strong> <span id="ciAlertMsg"></span>
  <button type="button" class="btn-close" onclick="document.getElementById('ciAlert').classList.add('d-none')"></button>
</div>

<style>
.area-card { transition: .2s; }
.area-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,.1); }
.area-body ul { list-style: disc; padding-left: 1.2rem; }
.area-body li { list-style: disc; }
</style>

<script>
function toggleArea(el) {
  const body = el.nextElementSibling;
  const icon = el.querySelector('i');
  const abierto = body.style.display === 'block';
  body.style.display = abierto ? 'none' : 'block';
  icon.classList.toggle('bi-chevron-right', abierto);
  icon.classList.toggle('bi-chevron-down', !abierto);
}
function actualizarTotal() {
  const checkboxes = document.querySelectorAll('input[name="examenes[]"]:checked');
  document.getElementById('contador').textContent = checkboxes.length + ' seleccionados';
  let total = 0;
  checkboxes.forEach(cb => {
    const precio = parseFloat(cb.closest('li').querySelector('.badge').textContent.replace('Bs. ',''));
    total += precio;
  });
  document.getElementById('totalPrecio').textContent = 'Bs. ' + total.toFixed(2);
}
document.querySelectorAll('input[name="examenes[]"]').forEach(cb => cb.addEventListener('change', actualizarTotal));
function checkCi(ci) {
  if (!ci || ci.length < 4) return;
  fetch("{{ url('/pacientes/check') }}/" + ci)
    .then(r => r.json())
    .then(data => {
      const a = document.getElementById('ciAlert'), m = document.getElementById('ciAlertMsg'), f = document.getElementById('ciFeedback'), i = document.getElementById('ciInput');
      if (data.existe) {
        a.classList.remove('d-none'); m.textContent = data.paciente.nombre_completo + ' ya registrado. Se reutilizará.';
        f.textContent = '⚠️ Existe: ' + data.paciente.nombre_completo; f.className = 'form-text text-warning fw-bold';
        if (!sessionStorage.getItem('ciWarn_' + ci)) { alert('⚠️ CI Duplicado\nCI ' + ci + ' ya existe: ' + data.paciente.nombre_completo); sessionStorage.setItem('ciWarn_' + ci, '1'); }
      } else { a.classList.add('d-none'); f.textContent = '✓ Disponible'; f.className = 'form-text text-success'; }
    }).catch(() => {});
}
</script>
@endsection