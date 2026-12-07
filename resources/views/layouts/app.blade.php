<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title','DIALAB LIS')</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="{{ asset('css/dialab.css') }}" rel="stylesheet">
@stack('head')
</head>
<body class="dialab-shell">
<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <span class="dialab-mark" aria-hidden="true"><i class="bi bi-activity"></i></span>
    <div class="sidebar-brand-copy">
      <div style="line-height:1">DIALAB</div>
      <small class="brand-caption">Laboratorio Clínico</small>
    </div>
  </div>

  <nav aria-label="Navegación principal">
    <div class="py-2">
      <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"><i class="bi bi-speedometer2" aria-hidden="true"></i> <span class="sidebar-label">Panel principal</span></a>
    </div>

    @if(in_array(auth()->user()->rol, ['Administrador']))
    <div class="nav-section">Administración</div>
    <a href="{{ route('admin.usuarios') }}" class="nav-link {{ request()->routeIs('admin.usuarios*') ? 'active' : '' }}"><i class="bi bi-people" aria-hidden="true"></i> <span class="sidebar-label">Usuarios</span></a>
    <a href="{{ route('admin.pacientes') }}" class="nav-link {{ request()->routeIs('admin.pacientes') ? 'active' : '' }}"><i class="bi bi-person-vcard" aria-hidden="true"></i> <span class="sidebar-label">Pacientes</span></a>
    <a href="{{ route('admin.logs') }}" class="nav-link {{ request()->routeIs('admin.logs') ? 'active' : '' }}"><i class="bi bi-journal-text" aria-hidden="true"></i> <span class="sidebar-label">Logs Auditoría</span></a>
    <a href="{{ route('admin.backups') }}" class="nav-link {{ request()->routeIs('admin.backups*') ? 'active' : '' }}"><i class="bi bi-cloud-arrow-down" aria-hidden="true"></i> <span class="sidebar-label">Backups</span></a>
    @endif

    @if(in_array(auth()->user()->rol, ['Administrador','Recepcionista','Bioquimico']))
    <div class="nav-section">Recepción</div>
    <a href="{{ route('pacientes.crear') }}" class="nav-link {{ request()->routeIs('pacientes.crear') ? 'active' : '' }}"><i class="bi bi-person-plus" aria-hidden="true"></i> <span class="sidebar-label">Registrar Paciente</span></a>
    @if(in_array(auth()->user()->rol, ['Administrador','Recepcionista']))
    <a href="{{ route('citas.index') }}" class="nav-link {{ request()->routeIs('citas.*') ? 'active' : '' }}"><i class="bi bi-calendar-event" aria-hidden="true"></i> <span class="sidebar-label">Citas</span></a>
    @endif
    @endif

    @if(in_array(auth()->user()->rol, ['Administrador','Recepcionista','Bioquimico']))
    <div class="nav-section">Laboratorio</div>
    <a href="{{ route('muestras.index') }}" class="nav-link {{ request()->routeIs('muestras.*') ? 'active' : '' }}"><i class="bi bi-droplet" aria-hidden="true"></i> <span class="sidebar-label">Muestras</span></a>
    <a href="{{ route('priorizacion.index') }}" class="nav-link {{ request()->routeIs('priorizacion.*') ? 'active' : '' }}"><i class="bi bi-list-ol" aria-hidden="true"></i> <span class="sidebar-label">Priorización</span></a>
    <a href="{{ route('ordenes.pendientes') }}" class="nav-link {{ request()->routeIs('ordenes.pendientes') ? 'active' : '' }}"><i class="bi bi-clipboard2-pulse" aria-hidden="true"></i> <span class="sidebar-label">Órdenes Pendientes</span></a>
    <a href="{{ route('resultados.index') }}" class="nav-link {{ request()->routeIs('resultados.*') ? 'active' : '' }}"><i class="bi bi-clipboard-check" aria-hidden="true"></i> <span class="sidebar-label">Resultados</span></a>

    <div class="nav-section">Reportes</div>
    <a href="{{ route('laboratorio.reportes') }}" class="nav-link {{ request()->routeIs('laboratorio.reportes') ? 'active' : '' }}"><i class="bi bi-graph-up" aria-hidden="true"></i> <span class="sidebar-label">Reportes</span></a>
    @endif

    @if(auth()->user()->rol==='Paciente')
    <div class="nav-section">Paciente</div>
    <a href="{{ route('paciente.citas.index') }}" class="nav-link {{ request()->routeIs('paciente.citas.*') ? 'active' : '' }}"><i class="bi bi-calendar-check" aria-hidden="true"></i> <span class="sidebar-label">Mis Citas</span></a>
    <a href="{{ route('dashboard') }}#resultados" class="nav-link"><i class="bi bi-file-earmark-medical" aria-hidden="true"></i> <span class="sidebar-label">Mis Resultados</span></a>
    @endif

  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-profile d-flex align-items-center gap-2">
      <div class="rounded-circle bg-white text-dark d-grid" style="width:36px;height:36px;place-items:center;font-weight:700">{{ strtoupper(substr(auth()->user()->name,0,1)) }}</div>
      <div style="line-height:1.1">
        <div style="font-size:.9rem; font-weight:600">{{ auth()->user()->name }}</div>
        <small style="opacity:.7">{{ auth()->user()->email }}</small><br>
        <span class="badge badge-role mt-1">{{ auth()->user()->rol }}</span>
      </div>
    </div>
    <form action="{{ route('logout') }}" method="POST" class="mt-3">@csrf<button class="btn btn-outline-light btn-sm w-100"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> <span class="sidebar-label">Cerrar sesión</span></button></form>
  </div>
</aside>

<!-- Content -->
<div class="dialab-content">
  <div class="topbar">
    <div class="topbar-heading">
      <p class="topbar-title">@yield('top_title', 'Panel principal')</p>
      <div class="topbar-subtitle">@yield('top_subtitle', 'Sistema de Información de Laboratorio')</div>
    </div>
    <div class="module-finder" hidden>
      <button type="button" class="btn btn-outline-secondary" aria-label="Buscar módulos" aria-expanded="false" aria-controls="module-finder-panel">
        <i class="bi bi-search" aria-hidden="true"></i><span class="d-none d-md-inline ms-2">Buscar módulos</span>
      </button>
      <div id="module-finder-panel" class="module-finder-panel" hidden></div>
    </div>
  </div>

  <main class="dialab-main">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm">
            {{ session('success') }}
            @foreach(session('muestras_revision', []) as $id => $codigo)
                <a class="alert-link d-inline-block ms-2" href="{{ route('muestras.show', $id) }}">Revisar {{ $codigo }}</a>
            @endforeach
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif
    @if(session('ci_duplicado'))<div class="alert alert-warning alert-dismissible fade show border-warning shadow-sm"><strong>⚠️ CI Duplicado:</strong> {{ session('ci_duplicado') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if($errors->any())<div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <div id="ciAlert" class="alert alert-warning alert-dismissible fade show d-none shadow-sm"><strong>⚠️ Atención:</strong> <span id="ciAlertMsg"></span><button type="button" class="btn-close" onclick="document.getElementById('ciAlert').classList.add('d-none')"></button></div>
    @yield('content')
  </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
@php
  $moduleFinder = 'resources/js/module-finder.jsx';
  $manifest = public_path('build/manifest.json');
  $assets = is_file($manifest) ? json_decode(file_get_contents($manifest), true) : [];
@endphp
@if (is_file(public_path('hot')) || isset($assets[$moduleFinder]))
  @viteReactRefresh
  @vite($moduleFinder)
@endif
@stack('scripts')
</body>
</html>
