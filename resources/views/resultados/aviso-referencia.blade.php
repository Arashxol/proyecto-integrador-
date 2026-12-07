<div id="{{ $campoId }}-aviso" class="small text-warning-emphasis fw-semibold"
     data-referencia="{{ $referencia }}" aria-live="polite" aria-atomic="true"></div>

@pushOnce('scripts')
    <script src="{{ asset('js/alerta-resultado.js') }}" defer></script>
@endPushOnce
