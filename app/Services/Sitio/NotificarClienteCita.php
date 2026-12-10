<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use App\Mail\CitaRecibidaMail;
use App\Models\Cita;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Correo al cliente con el estado de su cita (sin costo por mensaje). Un mismo correo recibe como máximo 3 al día por
 * taller, para que nadie use el formulario público para mandar correo a un tercero.
 */
final class NotificarClienteCita
{
    public function enviar(Cita $cita): void
    {
        if (blank($cita->correo) || ! in_array($cita->estatus, Cita::ESTATUS_ACTIVOS, true)) {
            return;
        }

        $llave = "cita-correo:{$cita->taller_id}:".strtolower((string) $cita->correo);

        if (RateLimiter::tooManyAttempts($llave, 3)) {
            return;
        }

        RateLimiter::hit($llave, 86400);

        Mail::to($cita->correo)->send(new CitaRecibidaMail($cita->loadMissing('taller', 'articulo')));
    }
}
