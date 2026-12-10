<?php

declare(strict_types=1);

namespace App\Services\Recordatorios;

use App\Models\OrdenServicio;
use App\Models\Recordatorio;

/** Crea el "Próximo Servicio" de una orden Mayor/Menor cuando queda Lista o Entregada. */
class RecordatorioDesdeOrden
{
    public function handle(OrdenServicio $orden): ?Recordatorio
    {
        if (! in_array($orden->estatus, ['Listo', 'Entregado'], true)
            || ! in_array($orden->tipo_servicio, ['Mayor', 'Menor'], true)) {
            return null;
        }

        $vehiculo = $orden->vehiculo;
        $taller = $orden->taller;

        // Sin cliente no hay a quién avisar (los recordatorios exigen cliente).
        if ($vehiculo === null || $taller === null || ! $vehiculo->cliente_id) {
            return null;
        }

        $mayor = $orden->tipo_servicio === 'Mayor';
        $meses = (int) ($mayor ? $taller->intervalo_meses_mayor : $taller->intervalo_meses_menor);
        $intervaloKm = (int) ($mayor ? $taller->intervalo_km_mayor : $taller->intervalo_km_menor);
        $km = $orden->kilometraje_servicio ?? ($vehiculo->kilometraje ?: null);

        $existente = Recordatorio::where('orden_servicio_id', $orden->id)->first();

        // Ya enviado o gestionado: no se toca.
        if ($existente && ($existente->whatsapp_enviado_at || $existente->estatus !== 'Pendiente')) {
            return $existente;
        }

        return Recordatorio::updateOrCreate(
            ['orden_servicio_id' => $orden->id],
            [
                'taller_id' => $orden->taller_id,
                'cliente_id' => $vehiculo->cliente_id,
                'vehiculo_id' => $vehiculo->id,
                'fecha_programada' => now()->addMonths($meses)->toDateString(),
                'motivo' => 'Servicio '.($mayor ? 'mayor' : 'menor'),
                'nivel_importancia' => 'Media',
                'tipo_servicio' => $orden->tipo_servicio,
                'km_servicio' => $km,
                'km_proximo' => $km ? $km + $intervaloKm : null,
                'enviar_whatsapp_automatico' => (bool) $taller->recordatorios_activo,
            ],
        );
    }
}
