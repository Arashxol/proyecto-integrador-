@if($prioridad)
    <span class="badge {{ ['urgente' => 'text-bg-danger', 'preferente' => 'text-bg-warning', 'rutinaria' => 'text-bg-secondary'][$prioridad] }}">{{ ucfirst($prioridad) }}</span>
@else
    <span class="text-muted">Sin prioridad</span>
@endif
