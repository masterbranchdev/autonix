<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Cita;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Recordatorio al cliente, ~24 h antes de su cita confirmada. */
class CitaRecordatorioMail extends Mailable
{
    public function __construct(public Cita $cita) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Recordatorio: mañana tienes cita en {$this->cita->taller->nombre_comercial}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.cita-recordatorio', with: [
            'cita' => $this->cita,
            'taller' => $this->cita->taller,
            'cuando' => $this->cita->inicia_at->locale('es')->isoFormat('dddd D [de] MMMM [a las] h:mm A'),
            'servicio' => $this->cita->es_diagnostico ? 'Diagnóstico' : (string) ($this->cita->articulo?->nombre ?? 'Servicio'),
        ]);
    }
}
