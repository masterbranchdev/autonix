<?php

$appUrl = parse_url((string) env('APP_URL', 'http://localhost'));

return [
    /*
    | Dominio base de los sitios públicos de los talleres: cada taller vive en {slug}.{dominio}
    | (ej. r-motors.app.autonix.com.mx). Requiere un dominio wildcard (*.app.autonix.com.mx) en el hosting.
    */
    'dominio' => env('SITIO_DOMINIO', $appUrl['host'] ?? 'localhost'),

    'esquema' => env('SITIO_ESQUEMA', $appUrl['scheme'] ?? 'https'),
];
