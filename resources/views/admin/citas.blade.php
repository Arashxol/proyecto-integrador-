@extends('layouts.app')
@section('title','Citas - DIALAB')
@section('top_title','Gestión de Citas')
@section('top_subtitle','Agenda de pacientes')

@section('content')
<details class="card shadow-sm mb-3" @if($errors->any()) open @endif>
    <summary class="card-header bg-white fw-semibold">
        <i class="bi bi-calendar-plus me-1" aria-hidden="true"></i> Nueva cita
    </summary>
    <div class="card-body">
        @if($pacientes->isEmpty())
            <p class="mb-0">Para agendar una cita, primero <a href="{{ route('pacientes.crear') }}">registra un paciente</a>.</p>
        @else
            <form action="{{ route('citas.crear') }}" method="POST" class="row g-3">
                @csrf
                <div class="col-12 col-md-6">
                    <label for="cita-paciente" class="form-label">Paciente</label>
                    <select id="cita-paciente" name="paciente_id" class="form-select" required>
                        <option value="">Selecciona por nombre o CI</option>
                        @foreach($pacientes as $paciente)
                            <option value="{{ $paciente->id }}" @selected(old('paciente_id') == $paciente->id)>
                                {{ $paciente->nombre_completo }} · CI {{ $paciente->ci }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="cita-fecha" class="form-label">Fecha</label>
                    <input id="cita-fecha" type="date" name="fecha" class="form-control" min="{{ today()->toDateString() }}" value="{{ old('fecha', today()->toDateString()) }}" required>
                </div>
                <div class="col-6 col-md-3">
                    <label for="cita-hora" class="form-label">Hora</label>
                    <input id="cita-hora" type="time" name="hora" class="form-control" value="{{ old('hora') }}" required>
                </div>
                <div class="col-12 col-sm-6">
                    <label for="cita-tipo" class="form-label">Tipo</label>
                    <select id="cita-tipo" name="tipo" class="form-select" required>
                        @foreach($tipos as $tipo)
                            <option @selected(old('tipo', $tipos[0]) === $tipo)>{{ $tipo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6">
                    <label for="cita-estado" class="form-label">Estado inicial</label>
                    <select id="cita-estado" name="estado" class="form-select" required>
                        <option @selected(old('estado', 'Pendiente') === 'Pendiente')>Pendiente</option>
                        <option @selected(old('estado') === 'Confirmada')>Confirmada</option>
                    </select>
                </div>
                <div class="col-12">
                    <label for="cita-motivo" class="form-label">Motivo (opcional)</label>
                    <textarea id="cita-motivo" name="motivo" class="form-control" rows="2" maxlength="1000">{{ old('motivo') }}</textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Agendar cita</button>
                </div>
            </form>
        @endif
    </div>
</details>

<div class="card shadow-sm mb-3">
<div class="card-body">
<form method="GET" class="row g-2">
<div class="col-md-4"><input name="buscar" value="{{ request('buscar') }}" placeholder="Nombre o CI" class="form-control"></div>
<div class="col-md-3"><input type="date" name="fecha" value="{{ request('fecha') }}" class="form-control"></div>
<div class="col-md-2"><select name="estado" class="form-select"><option value="">Todos</option>@foreach(['Pendiente','Confirmada','Cancelada','Completada'] as $e)<option value="{{ $e }}" @selected(request('estado')==$e)>{{ $e }}</option>@endforeach</select></div>
<div class="col-md-3 d-flex gap-1"><button class="btn btn-primary w-50">Filtrar</button><a href="{{ route('citas.index') }}" class="btn btn-outline-secondary w-50">Limpiar</a></div>
</form>
</div>
</div>
<div class="card shadow-sm">
<div class="table-responsive"><table class="table table-hover mb-0 align-middle"><thead class="table-light"><tr><th>Paciente</th><th>Fecha/Hora</th><th>Tipo</th><th>Estado</th><th>Motivo</th><th>Acción</th></tr></thead><tbody>
@forelse($citas as $c)<tr><td>{{ $c->paciente->nombre_completo }}<br><small class="text-muted">CI: {{ $c->paciente->ci }}</small></td><td>{{ \Carbon\Carbon::parse($c->fecha)->format('d/m/Y') }} {{ \Carbon\Carbon::parse($c->hora)->format('H:i') }}</td><td>{{ $c->tipo }}</td><td><span class="badge bg-{{ $c->estado==='Confirmada'?'success':($c->estado==='Pendiente'?'warning':'secondary') }}">{{ $c->estado }}</span></td><td><small>{{ $c->motivo ?? '-' }}</small></td><td><form action="{{ route('citas.estado', $c->id) }}" method="POST" class="d-flex gap-1">@csrf<select name="estado" class="form-select form-select-sm">@foreach(['Pendiente','Confirmada','Cancelada','Completada'] as $e)<option value="{{ $e }}" @selected($c->estado==$e)>{{ $e }}</option>@endforeach</select><button class="btn btn-sm btn-primary">OK</button></form></td></tr>
@empty<tr><td colspan="6" class="text-center py-4 text-muted">No hay citas.</td></tr>@endforelse
</tbody></table></div>
<div class="card-footer">{{ $citas->links() }}</div>
</div>
@endsection
