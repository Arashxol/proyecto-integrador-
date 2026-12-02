@extends('layouts.app')
@section('title','Pacientes - DIALAB')
@section('top_title','Pacientes Registrados')
@section('top_subtitle','Listado con conteo de órdenes')

@section('content')
<form method="GET" action="{{ route('admin.pacientes') }}" class="card card-body shadow-sm mb-3">
    <label for="paciente-buscar" class="form-label">Buscar paciente</label>
    <div class="d-flex flex-wrap gap-2">
        <input id="paciente-buscar" name="buscar" value="{{ $filtros['buscar'] ?? '' }}" class="form-control w-auto flex-grow-1" placeholder="Nombre, CI o correo" maxlength="150">
        <button class="btn btn-primary">Buscar</button>
        <a class="btn btn-outline-secondary" href="{{ route('admin.pacientes') }}">Limpiar</a>
    </div>
</form>
<div class="card shadow-sm">
<div class="table-responsive"><table class="table table-hover mb-0 align-middle"><thead class="table-light"><tr><th>CI</th><th>Nombre</th><th>Edad/Sexo</th><th>Contacto</th><th>Órdenes</th><th>Registro</th></tr></thead><tbody>
@forelse($pacientes as $p)<tr><td><span class="badge bg-light text-dark border">{{ $p->ci }}</span></td><td class="fw-semibold">{{ $p->nombre_completo }}</td><td>{{ $p->edad }} / <span class="badge bg-secondary">{{ $p->sexo }}</span></td><td><small>{{ $p->email }}<br>{{ $p->telefono }}</small></td><td><span class="badge bg-primary">{{ $p->ordenes_count }}</span></td><td><small>{{ $p->fecha_registro }}</small></td></tr>@empty<tr><td colspan="6" class="text-center py-4 text-muted">No se encontraron pacientes.</td></tr>@endforelse
</tbody></table></div>
<div class="card-footer">{{ $pacientes->links() }}</div>
</div>
@endsection
