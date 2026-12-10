<?php

declare(strict_types=1);

namespace App\Services\Recordatorios;

use App\Models\OrdenServicio;
use App\Models\Recordatorio;
use App\Models\Taller;
use App\Models\UsoRecordatorio;
use App\Services\Messaging\Zernio\ZernioService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Envía los recordatorios que vencen pronto, respetando el tope mensual de cada taller. */
class EnviarRecordatoriosWhatsApp
{
    public function __construct(private readonly ZernioService $zernio) {}

    /** @return array{enviados: int, omitidos: int, topados: int, fallidos: int} */
    public function run(): array
    {
        $stats = ['enviados' => 0, 'omitidos' => 0, 'topados' => 0, 'fallidos' => 0];
        $topados = [];

        Recordatorio::query()
            ->with(['cliente', 'vehiculo', 'taller', 'ordenServicio'])
            ->where('estatus', 'Pendiente')
            ->where('enviar_whatsapp_automatico', true)
            ->whereNull('whatsapp_enviado_at')
            ->whereDate('fecha_programada', '<=', today()->addDays((int) config('recordatorios.dias_anticipacion')))
            ->whereDate('fecha_programada', '>=', today()->subDays((int) config('recordatorios.dias_gracia_vencido')))
            ->whereHas('taller', fn ($q) => $q
                ->where('recordatorios_activo', true)
                ->where('activo', true)
                ->where('zernio_necesita_reconexion', false)
                ->where(fn ($q) => $q->whereNull('vencimiento_suscripcion')->orWhereDate('vencimiento_suscripcion', '>=', today())))
            ->orderBy('fecha_programada')
            ->chunkById(100, function ($lote) use (&$stats, &$topados): void {
                foreach ($lote as $r) {
                    if (isset($topados[$r->taller_id])) {
                        $stats['topados']++;

                        continue;
                    }

                    $resultado = $this->procesar($r);

                    if ($resultado === 'tope') {
                        $topados[$r->taller_id] = true;
                        $stats['topados']++;
                    } else {
                        $stats[$resultado]++;
                    }
                }
            });

        return $stats;
    }

    /** @return 'enviados'|'omitidos'|'fallidos'|'tope' */
    private function procesar(Recordatorio $r): string
    {
        $telefono = $r->cliente?->telefono;

        if (ZernioService::normalizePhone($telefono) === null) {
            $r->update(['whatsapp_error' => 'Cliente sin teléfono válido']);

            return 'omitidos';
        }

        // El vehículo ya volvió después de crearse el recordatorio: no hace falta avisar.
        $regreso = OrdenServicio::where('vehiculo_id', $r->vehiculo_id)
            ->where('id', '!=', $r->orden_servicio_id ?? 0)
            ->where('created_at', '>', $r->created_at)
            ->exists();

        if ($regreso) {
            $r->update(['estatus' => 'Completado', 'observaciones_seguimiento' => 'Cerrado automáticamente: el vehículo ya regresó al taller.']);

            return 'omitidos';
        }

        // Tiene una orden abierta ahora mismo (no es la que originó el recordatorio).
        $abierta = OrdenServicio::where('vehiculo_id', $r->vehiculo_id)
            ->where('id', '!=', $r->orden_servicio_id ?? 0)
            ->where('estatus', '!=', 'Entregado')
            ->exists();

        if ($abierta) {
            return 'omitidos';
        }

        // Reclamo atómico: si dos procesos corren a la vez, solo uno envía.
        $reclamado = Recordatorio::whereKey($r->id)->whereNull('whatsapp_enviado_at')->update(['whatsapp_enviado_at' => now()]);

        if ($reclamado === 0) {
            return 'omitidos';
        }

        if (! $this->reservarCupo($r->taller_id)) {
            Recordatorio::whereKey($r->id)->update(['whatsapp_enviado_at' => null]);
            Log::warning('Recordatorios: taller alcanzó su tope mensual', ['taller_id' => $r->taller_id]);

            return 'tope';
        }

        try {
            $envio = $this->zernio->sendReminderTemplate($r->taller, (string) $telefono, RecordatorioMensaje::params($r), "recordatorio-{$r->id}");
        } catch (Throwable $e) {
            Recordatorio::whereKey($r->id)->update([
                'whatsapp_enviado_at' => null,
                'whatsapp_error' => mb_substr($e->getMessage(), 0, 255),
            ]);
            $this->liberarCupo($r->taller_id);
            report($e);

            return 'fallidos';
        }

        $r->update([
            'whatsapp_message_id' => $envio['messageId'],
            'whatsapp_estado' => 'enviado',
            'whatsapp_estado_at' => now(),
            'whatsapp_error' => null,
            'estatus' => 'Contactado',
            'observaciones_seguimiento' => trim(($r->observaciones_seguimiento ? $r->observaciones_seguimiento."\n" : '').'WhatsApp automático enviado el '.now()->format('d/m/Y').'.'),
        ]);

        return 'enviados';
    }

    private function reservarCupo(int $tallerId): bool
    {
        return DB::transaction(function () use ($tallerId): bool {
            $taller = Taller::whereKey($tallerId)->lockForUpdate()->first();
            $periodo = now()->format('Y-m');

            if ($taller === null) {
                return false;
            }

            if ($taller->mensajes_wa_periodo !== $periodo) {
                $taller->mensajes_wa_mes = 0;
                $taller->mensajes_wa_periodo = $periodo;
            }

            if ($taller->mensajes_wa_mes >= $taller->tope_mensajes_mensual) {
                $taller->save();

                return false;
            }

            $taller->mensajes_wa_mes++;
            $taller->save();

            // Histórico mensual (para el reporte de costo vs. cobro)
            UsoRecordatorio::firstOrCreate(['taller_id' => $tallerId, 'periodo' => $periodo]);
            UsoRecordatorio::where('taller_id', $tallerId)->where('periodo', $periodo)->increment('mensajes');

            return true;
        });
    }

    private function liberarCupo(int $tallerId): void
    {
        Taller::whereKey($tallerId)->where('mensajes_wa_mes', '>', 0)->decrement('mensajes_wa_mes');
        UsoRecordatorio::where('taller_id', $tallerId)->where('periodo', now()->format('Y-m'))->where('mensajes', '>', 0)->decrement('mensajes');
    }
}
