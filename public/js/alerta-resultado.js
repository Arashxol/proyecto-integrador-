(() => {
    const numero = '[+-]?\\d+(?:[.,]\\d+)?';
    const unidad = '[a-zµμ%][a-zµμ%0-9/^·-]*';
    const medicion = new RegExp(`^(${numero})(?:\\s*(${unidad}))?$`, 'iu');
    const rango = new RegExp(`^(${numero})\\s*(?:[-–—]|a)\\s*(${numero})(?:\\s*(${unidad}))?$`, 'iu');
    const limite = new RegExp(`^(<=|>=|<|>|≤|≥|menor a|mayor a|hasta)\\s*(${numero})(?:\\s*(${unidad}))?$`, 'iu');
    const convertir = texto => Number(texto.replace(',', '.'));
    const normalizarUnidad = texto => texto?.toLowerCase().replaceAll('μ', 'µ');

    function fueraDeReferencia(valor, referencia) {
        const resultado = medicion.exec(valor.trim());
        if (!resultado) return false;

        const cantidad = convertir(resultado[1]);
        if (!Number.isFinite(cantidad)) return false;

        const unidadResultado = normalizarUnidad(resultado[2]);
        const coincideUnidad = esperada => !unidadResultado || unidadResultado === normalizarUnidad(esperada);
        const intervalo = rango.exec(referencia.trim());
        if (intervalo) {
            const minimo = convertir(intervalo[1]);
            const maximo = convertir(intervalo[2]);
            return coincideUnidad(intervalo[3]) && minimo <= maximo && (cantidad < minimo || cantidad > maximo);
        }

        const extremo = limite.exec(referencia.trim());
        if (!extremo || !coincideUnidad(extremo[3])) return false;

        const umbral = convertir(extremo[2]);
        switch (extremo[1].toLowerCase()) {
            case '<':
            case 'menor a':
                return cantidad >= umbral;
            case '>':
            case 'mayor a':
                return cantidad <= umbral;
            case '>=':
            case '≥':
                return cantidad < umbral;
            default:
                return cantidad > umbral;
        }
    }

    function actualizar(campo) {
        const aviso = document.getElementById(campo.getAttribute('aria-describedby'));
        if (!aviso) return;

        const mensaje = fueraDeReferencia(campo.value, aviso.dataset.referencia)
            ? 'Resultado fuera del rango de referencia. Verifica el valor y la unidad antes de guardar.'
            : '';
        if (aviso.textContent !== mensaje) aviso.textContent = mensaje;
    }

    document.addEventListener('input', evento => {
        if (evento.target.matches('[data-alerta-resultado]')) actualizar(evento.target);
    });
    document.querySelectorAll('[data-alerta-resultado]').forEach(actualizar);
})();
