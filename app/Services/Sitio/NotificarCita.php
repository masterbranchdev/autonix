<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use App\Models\Cita;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Mail;

/** Avisa al taller de una cita nueva: campanita del panel para quien puede ver citas, y correo si configuró uno. */
final class NotificarCita
{
    public static function enviar(Cita $cita): void
    {
        $taller = $cita->taller;
        $cuando = $cita->inicia_at->locale('es')->isoFormat('ddd D MMM, h:mm A');
        $servicio = $cita->es_diagnostico ? 'Diagnóstico' : (string) ($cita->articulo?->nombre ?? 'Servicio');
        $estado = $cita->estatus === 'Confirmada' ? 'confirmada automáticamente' : 'pendiente de confirmar';
        $cuerpo = "{$cita->nombre} · {$servicio} · {$cuando} ({$estado})";

        $usuarios = User::query()
            ->where('taller_id', $taller->getKey())
            ->get()
            ->filter(fn (User $u): bool => $u->can('view_any_cita'));

        if ($usuarios->isNotEmpty()) {
            Notification::make()
                ->title('Nueva cita desde el sitio web')
                ->body($cuerpo)
                ->icon('heroicon-o-calendar-days')
                ->warning()
                ->sendToDatabase($usuarios);
        }

        if (filled($taller->agenda_notificar_correo)) {
            $pendiente = $cita->estatus !== 'Confirmada';
            $asunto = ($pendiente ? 'Cita pendiente de confirmar' : 'Nueva cita')." - {$cita->nombre} - {$cuando}";

            Mail::raw(
                ($pendiente ? "Tienes una cita PENDIENTE DE CONFIRMAR.\n\n" : '')."Nueva cita en {$taller->nombre_comercial}\n\n{$cuerpo}\nTeléfono: {$cita->telefono}\n\nRevísala en tu panel de Autonix > Citas.",
                fn ($m) => $m->to($taller->agenda_notificar_correo)->subject($asunto),
            );
        }
    }
}
