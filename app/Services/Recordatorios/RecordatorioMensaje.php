<?php

declare(strict_types=1);

namespace App\Services\Recordatorios;

use App\Models\OrdenServicio;
use App\Models\Recordatorio;
use Illuminate\Support\Str;

/**
 * Variables de la plantilla de WhatsApp (en orden):
 * {{1}} cliente · {{2}} vehículo · {{3}} servicio · {{4}} cuándo / referencia · {{5}} taller · {{6}} contacto
 *
 * Texto sugerido para Meta (categoría MARKETING, es_MX):
 * "Hola {{1}}, te saludamos de {{5}}. Te recordamos que a tu {{2}} ya le toca: {{3}}, {{4}}. Para agendar tu cita hazlo aquí: {{6}} ¡Te esperamos!"
 * (Meta no acepta que el texto termine en una variable: por eso el cierre.)
 *
 * @return list<string>
 */
class RecordatorioMensaje
{
    public static function params(Recordatorio $r): array
    {
        $cliente = trim(Str::before(trim((string) $r->cliente?->nombre), ' ')) ?: 'cliente';
        $v = $r->vehiculo;
        $vehiculo = trim(($v?->marca ?? '').' '.($v?->modelo ?? '').' '.($v?->anio ?? '')) ?: 'vehículo';
        $taller = $r->taller;

        return array_map(self::clean(...), [
            $cliente,
            $vehiculo,
            Str::lower((string) $r->motivo),
            self::cuando($r),
            $taller?->nombre_comercial ?: 'tu taller',
            self::contacto($taller?->whatsapp_publico ?: $taller?->telefono),
        ]);
    }

    private static function cuando(Recordatorio $r): string
    {
        $ultima = $r->ordenServicio?->fecha_ingreso
            ?? OrdenServicio::where('vehiculo_id', $r->vehiculo_id)->latest('fecha_ingreso')->value('fecha_ingreso')
            ?? $r->created_at;

        $texto = 'conforme a tu última visita del '.\Illuminate\Support\Carbon::parse($ultima)->locale('es')->translatedFormat('j \d\e F \d\e Y');

        if ($r->km_proximo) {
            $texto .= ' (a los '.number_format($r->km_proximo).' km aprox.)';
        }

        return $texto;
    }

    /** URL tal cual; un número se convierte en enlace de WhatsApp para que el cliente toque y agende. */
    public static function contacto(?string $valor): string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return 'nuestro taller';
        }

        if (preg_match('#^https?://#i', $valor)) {
            return $valor;
        }

        $tel = \App\Services\Messaging\Zernio\ZernioService::normalizePhone($valor);

        return $tel ? "https://wa.me/{$tel}" : $valor;
    }

    /** WhatsApp no admite saltos de línea ni espacios múltiples dentro de una variable. */
    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
