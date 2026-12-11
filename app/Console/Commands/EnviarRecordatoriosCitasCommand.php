<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\CitaRecordatorioMail;
use App\Models\Cita;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EnviarRecordatoriosCitasCommand extends Command
{
    protected $signature = 'citas:recordar';

    protected $description = 'Envía por correo el recordatorio a quienes tienen cita confirmada mañana (corrida diaria)';

    public function handle(): int
    {
        $enviados = 0;
        $fallidos = 0;

        Cita::query()
            ->with('taller', 'articulo')
            ->where('estatus', 'Confirmada')
            ->whereNotNull('correo')
            ->whereNull('recordatorio_enviado_at')
            ->whereBetween('inicia_at', [now()->addDay()->startOfDay(), now()->addDay()->endOfDay()])
            ->orderBy('id')
            ->each(function (Cita $cita) use (&$enviados, &$fallidos): void {
                // Agendadas el mismo día de la cita: ya recibieron su confirmación, no se les recuerda.
                if ($cita->created_at->isSameDay($cita->inicia_at)) {
                    return;
                }

                try {
                    Mail::to($cita->correo)->send(new CitaRecordatorioMail($cita));
                    $cita->forceFill(['recordatorio_enviado_at' => now()])->save();
                    $enviados++;
                } catch (Throwable $e) {
                    report($e);
                    $fallidos++;
                }
            });

        $this->info("Enviados: {$enviados} · Fallidos: {$fallidos}");

        return self::SUCCESS;
    }
}
