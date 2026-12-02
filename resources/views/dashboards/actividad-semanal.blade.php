<section class="card shadow-sm mb-4" aria-labelledby="actividad-semanal">
  <div class="card-body p-3 p-md-4">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
      <div>
        <h2 class="h5 mb-1" id="actividad-semanal">Órdenes de los últimos 7 días</h2>
        <p class="text-muted mb-0">{{ number_format(array_sum($actividadSemanal['dias']), 0, ',', '.') }} órdenes registradas</p>
      </div>
      <div class="d-flex flex-wrap gap-3">
        <div class="rounded-3 border px-3 py-2">
          <div class="small text-muted">Órdenes hoy</div>
          <div class="fs-5 fw-bold">{{ $actividadSemanal['ordenesHoy'] }}</div>
        </div>
        <a href="{{ route('citas.index') }}" class="rounded-3 border px-3 py-2 text-reset text-decoration-none">
          <div class="small text-muted">Citas por atender hoy</div>
          <div class="fs-5 fw-bold text-primary">{{ $actividadSemanal['citasHoy'] }}</div>
        </a>
      </div>
    </div>
    @php($maximo = max(1, max($actividadSemanal['dias'])))
    <ul class="list-unstyled d-grid gap-2 mb-0">
      @foreach ($actividadSemanal['dias'] as $fecha => $cantidad)
        <li class="d-flex align-items-center gap-3">
          <span class="text-nowrap">{{ $fecha }}</span>
          <div class="progress flex-grow-1" aria-hidden="true">
            <div class="progress-bar bg-primary" style="width: {{ $cantidad / $maximo * 100 }}%"></div>
          </div>
          <span class="text-end fw-semibold" style="min-width: 2ch">{{ $cantidad }}</span>
        </li>
      @endforeach
    </ul>
  </div>
</section>
