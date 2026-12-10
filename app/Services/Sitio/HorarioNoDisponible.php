<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use RuntimeException;

/** El horario elegido ya no está libre (otra persona lo tomó o salió del rango reservable). */
final class HorarioNoDisponible extends RuntimeException {}
