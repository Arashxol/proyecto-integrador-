@php
    $campoId = 'resultado-muestra-' . $muestra->id;
    $referencia = $muestra->resultado?->valores_referencia ?? $muestra->tipoAnalisis->valores_referencia;
    $resultadoAnterior = ($conservarEntrada ?? false) ? old('resultado') : null;
    $interpretacionAnterior = ($conservarEntrada ?? false) ? old('interpretacion') : null;
@endphp

<div class="mb-3">
    <label for="{{ $campoId }}" class="form-label fw-semibold">Resultado *</label>
    <textarea id="{{ $campoId }}" name="resultado" class="form-control" rows="2" required
              placeholder="Ej. 95 mg/dL" data-alerta-resultado
              aria-describedby="{{ $campoId }}-aviso">{{ is_string($resultadoAnterior) ? $resultadoAnterior : '' }}</textarea>
    @include('resultados.aviso-referencia')
</div>
<div class="mb-3">
    <label for="{{ $campoId }}-referencia" class="form-label">Valores de referencia</label>
    <input id="{{ $campoId }}-referencia" type="text" name="valores_referencia"
           class="form-control bg-light" value="{{ $referencia }}" readonly>
</div>
<div>
    <label for="{{ $campoId }}-interpretacion" class="form-label">Interpretación</label>
    <textarea id="{{ $campoId }}-interpretacion" name="interpretacion" class="form-control" rows="2">{{ is_string($interpretacionAnterior) ? $interpretacionAnterior : '' }}</textarea>
</div>
