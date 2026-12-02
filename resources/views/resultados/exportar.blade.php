<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Informe de resultados {{ $folio }}</title>
    <style>
        @page { margin: 50pt 36pt 48pt; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #172d3a; font: 9pt DejaVu Sans, sans-serif; line-height: 1.35; }
        .running-header { position: fixed; top: -31pt; left: 0; right: 0; border-bottom: 1pt solid #d7e4e8; padding-bottom: 6pt; }
        .running-header span { float: right; color: #49606c; }
        .running-footer { position: fixed; bottom: -26pt; left: 0; right: 0; border-top: 1pt solid #d7e4e8; padding-top: 6pt; color: #49606c; font-size: 8pt; }
        .hero { background: #103742; color: #fff; padding: 15pt 16pt; margin: 0 0 12pt; }
        .hero small { color: #9fe5d8; font-size: 8pt; }
        h1 { font-size: 19pt; margin: 4pt 0; line-height: 1.15; }
        h2 { font-size: 11pt; margin: 0 0 6pt; }
        .patient { background: #edf6f5; padding: 11pt 14pt; margin-bottom: 14pt; }
        .patient-name { font-size: 13pt; font-weight: bold; margin-bottom: 5pt; }
        .muted { color: #49606c; }
        .detail { font-size: 8pt; margin-top: 2pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        th, td { padding: 6pt; text-align: left; vertical-align: top; overflow-wrap: break-word; }
        th { background: #1b4e58; color: #fff; font-size: 8pt; }
        td { border-bottom: 1pt solid #dce7eb; }
        tbody tr:nth-child(even) { background: #f2f7f8; }
        .status { font-size: 8pt; font-weight: bold; }
        .validated { color: #096453; }
        .pending { color: #805300; }
        .rejected { color: #982c3c; }
        .signature { margin: 22pt 0 0 auto; width: 190pt; border-top: 1pt solid #9aadb4; text-align: center; padding-top: 6pt; page-break-inside: avoid; font-size: 8pt; }
        .empty { padding: 12pt; background: #f2f7f8; }
    </style>
</head>
<body>
    <div class="running-header"><strong>DIALAB</strong> · Laboratorio de análisis clínicos <span>{{ $folio }}</span></div>
    <div class="running-footer">Documento clínico confidencial · DIALAB LIS</div>

    <header class="hero">
        <small>HISTORIAL DE LABORATORIO</small>
        <h1>Informe de resultados</h1>
        <div>Emitido el {{ $emision->format('d/m/Y') }} a las {{ $emision->format('H:i') }}</div>
    </header>

    <section class="patient">
        <div class="muted">Paciente</div>
        <div class="patient-name">{{ $paciente->nombre_completo }}</div>
        <div><strong>CI:</strong> {{ $paciente->ci }} &nbsp; | &nbsp; <strong>Edad:</strong> {{ $paciente->edad }} años &nbsp; | &nbsp; <strong>Sexo:</strong> {{ $paciente->sexo }}</div>
    </section>

    <h2>Resultados registrados</h2>
    @if ($grupos->isEmpty())
        <p class="empty">No hay resultados registrados para este paciente.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th style="width: 23%">Análisis y orden</th>
                    <th style="width: 19%">Muestra</th>
                    <th style="width: 23%">Resultado</th>
                    <th style="width: 20%">Referencia</th>
                    <th style="width: 15%">Estado</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($grupos as $grupo)
                    @foreach ($grupo as $resultado)
                        @php
                            $muestra = $resultado->muestra;
                            $orden = $muestra->orden;
                            $estado = match ($resultado->estado) {
                                'Validado' => 'validated',
                                'Pendiente' => 'pending',
                                'Rechazado' => 'rejected',
                                default => '',
                            };
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $muestra->tipoAnalisis->nombre }}</strong>
                                <div class="detail muted">{{ $orden->codigo_orden }}</div>
                                <div class="detail muted">{{ \Illuminate\Support\Carbon::parse($orden->fecha_solicitud)->format('d/m/Y') }}</div>
                            </td>
                            <td>
                                {{ $muestra->codigo_muestra }}
                                <div class="detail muted">{{ $muestra->tipo_muestra }}</div>
                                @if ($muestra->fecha_recoleccion)
                                    <div class="detail muted">{{ \Illuminate\Support\Carbon::parse($muestra->fecha_recoleccion)->format('d/m/Y H:i') }}</div>
                                @endif
                            </td>
                            <td>
                                <strong>{{ $resultado->resultado !== '' ? $resultado->resultado : '—' }}</strong>
                                @if ($resultado->interpretacion)
                                    <div class="detail muted">{{ $resultado->interpretacion }}</div>
                                @endif
                            </td>
                            <td>{{ $resultado->valores_referencia ?? '—' }}</td>
                            <td>
                                <span class="status {{ $estado }}">{{ $resultado->estado }}</span>
                                @if ($resultado->fecha_validacion)
                                    <div class="detail muted">{{ $resultado->fecha_validacion->format('d/m/Y') }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
        <div class="signature">Firma y sello del bioquímico responsable</div>
    @endif
</body>
</html>
