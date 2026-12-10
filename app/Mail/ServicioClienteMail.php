<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\OrdenServicio;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo manual al cliente con el enlace de su expediente digital (mismo texto que los botones de WhatsApp). */
class ServicioClienteMail extends Mailable
{
    public const TIPOS = ['orden', 'listo', 'inspeccion', 'cotizacion'];

    public function __construct(public OrdenServicio $orden, public string $tipo)
    {
        $this->orden->loadMissing('vehiculo.cliente', 'taller');
    }

    public function envelope(): Envelope
    {
        $taller = $this->orden->taller?->nombre_comercial ?: 'Autonix';

        return new Envelope(subject: match ($this->tipo) {
            'listo' => "Tu vehículo está listo - {$taller}",
            'inspeccion' => "Resultados de la inspección de tu vehículo - {$taller}",
            'cotizacion' => "Presupuesto de tu vehículo - {$taller}",
            default => "Seguimiento de tu servicio - {$taller}",
        });
    }

    public function content(): Content
    {
        $vehiculo = $this->orden->vehiculo;
        $taller = $this->orden->taller;

        return new Content(view: 'emails.servicio-cliente', with: [
            'tipo' => $this->tipo,
            'cliente' => (string) $vehiculo?->cliente?->nombre,
            'vehiculo' => trim("{$vehiculo?->marca} {$vehiculo?->modelo}"),
            'taller' => $taller?->nombre_comercial ?: 'Autonix',
            'horario' => $taller?->horario_atencion,
            'domicilio' => $taller?->domicilio,
            'enlace' => route('portal.status', $this->orden->token_url),
        ]);
    }
}
