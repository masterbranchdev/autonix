<?php

return [
    // Días antes de la fecha programada en que se envía el WhatsApp.
    'dias_anticipacion' => (int) env('RECORDATORIOS_DIAS_ANTICIPACION', 15),

    // Si la fecha ya pasó hace más de N días, ya no se envía (el cliente probablemente ya resolvió).
    'dias_gracia_vencido' => (int) env('RECORDATORIOS_DIAS_GRACIA', 30),

    // Hora diaria del envío (zona horaria de la app).
    'hora_envio' => env('RECORDATORIOS_HORA_ENVIO', '10:00'),

    // Costo estimado por mensaje (MXN: tarifa Meta + proveedor). Verifica el real en tu cuenta de Zernio.
    'costo_por_mensaje' => (float) env('RECORDATORIOS_COSTO_MENSAJE', 1.2),

    // % del tope mensual a partir del cual se muestra la alerta.
    'alerta_porcentaje' => 80,

    // Vida útil estimada de servicios comunes: meses y km. Son referencias, el taller puede editar la fecha.
    'presets' => [
        'aceite' => ['label' => 'Cambio de aceite y filtro', 'meses' => 3, 'km' => 5000],
        'balatas' => ['label' => 'Cambio de balatas', 'meses' => 12, 'km' => 30000],
        'llantas_rotacion' => ['label' => 'Rotación y balanceo de llantas', 'meses' => 6, 'km' => 10000],
        'afinacion' => ['label' => 'Afinación', 'meses' => 12, 'km' => 30000],
        'bateria' => ['label' => 'Cambio de batería', 'meses' => 24, 'km' => null],
        'amortiguadores' => ['label' => 'Cambio de amortiguadores', 'meses' => 36, 'km' => 60000],
        'llantas' => ['label' => 'Cambio de llantas', 'meses' => 36, 'km' => 50000],
        'banda_distribucion' => ['label' => 'Banda de distribución', 'meses' => 60, 'km' => 100000],
    ],
];
