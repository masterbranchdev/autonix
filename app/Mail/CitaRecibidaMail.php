<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Cita;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;

/** Correo al cliente con el estado de su cita (recibida / confirmada / cancelada). */
class CitaRecibidaMail extends Mailable
{
    public function __construct(public Cita $cita, public bool $eraPendiente = false) {}

    public function envelope(): Envelope
    {
        $estado = match ($this->cita->estatus) {
            'Confirmada' => 'confirmada',
            'Cancelada' => $this->eraPendiente ? 'no confirmada (cancelada)' : 'cancelada',
            default => 'registrada como pendiente de confirmar por cupo',
        };

        return new Envelope(subject: "Tu cita en {$this->cita->taller->nombre_comercial} fue {$estado}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.cita', with: [
            'cita' => $this->cita,
            'urlCorreo' => URL::temporarySignedRoute('sitio.correo', now()->addDays(14), ['slug' => $this->cita->taller->slug, 'cita' => $this->cita->getKey()]),
            'taller' => $this->cita->taller,
            'confirmada' => $this->cita->estatus === 'Confirmada',
            'cancelada' => $this->cita->estatus === 'Cancelada',
            'eraPendiente' => $this->eraPendiente,
            'cuando' => $this->cita->inicia_at->locale('es')->isoFormat('dddd D [de] MMMM [a las] h:mm A'),
            'servicio' => $this->cita->es_diagnostico ? 'Diagnóstico' : (string) ($this->cita->articulo?->nombre ?? 'Servicio'),
        ]);
    }
}
