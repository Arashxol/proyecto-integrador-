<?php

return [
    'intervalo_minutos' => max(1, (int) env('PRIORIZACION_INTERVALO_MINUTOS', 15)),
    'zona_horaria' => env('PRIORIZACION_ZONA_HORARIA', 'America/La_Paz'),
];
