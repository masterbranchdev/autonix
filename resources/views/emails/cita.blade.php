<!DOCTYPE html>
<html lang="es">
<body style="margin:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<div style="max-width:560px;margin:0 auto;padding:24px;">
    <div style="background:#fff;border-radius:12px;padding:28px;">
        <h2 style="margin:0 0 8px;">{{ $cancelada ? ($eraPendiente ? 'Tu cita no pudo ser confirmada' : 'Tu cita fue cancelada') : ($confirmada ? '¡Tu cita está confirmada!' : 'Tu cita está pendiente de confirmar por cupo') }}</h2>
        <p>Hola {{ \Illuminate\Support\Str::before(trim($cita->nombre), ' ') }},</p>
        <p>
            @if ($cancelada)
                @if ($eraPendiente)
                    <strong>{{ $taller->nombre_comercial }}</strong> no pudo confirmar tu solicitud de cita y fue cancelada.
                @else
                    Tu cita en <strong>{{ $taller->nombre_comercial }}</strong> fue cancelada.
                @endif
                Si quieres reagendar, contáctanos o agenda de nuevo.
            @elseif ($confirmada)
                Tu cita en <strong>{{ $taller->nombre_comercial }}</strong> quedó confirmada.
            @else
                <strong>{{ $taller->nombre_comercial }}</strong> recibió tu solicitud, pero <strong>tu cita está pendiente de confirmar por cupo</strong>: el taller tiene un número limitado de lugares por día para este tipo de servicio. Te confirmará por teléfono o WhatsApp en cuanto revise su disponibilidad.
            @endif
        </p>
        <table style="width:100%;border-collapse:collapse;font-size:15px;">
            <tr><td style="padding:6px 0;color:#6b7280;">Fecha y hora</td><td style="padding:6px 0;"><strong>{{ $cuando }}</strong></td></tr>
            <tr><td style="padding:6px 0;color:#6b7280;">Servicio</td><td style="padding:6px 0;">{{ $servicio }}</td></tr>
            @if ($taller->domicilio)<tr><td style="padding:6px 0;color:#6b7280;">Dirección</td><td style="padding:6px 0;">{{ $taller->domicilio }}</td></tr>@endif
            @if ($taller->telefono || $taller->whatsapp_publico)<tr><td style="padding:6px 0;color:#6b7280;">Contacto</td><td style="padding:6px 0;">{{ $taller->whatsapp_publico ?: $taller->telefono }}</td></tr>@endif
        </table>
        @unless ($cancelada)
        <p style="margin-top:20px;"><a href="{{ $urlCorreo }}" style="display:inline-block;background:#1f2937;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:bold;">Confirmar mi correo</a></p>
        <p style="font-size:12px;color:#6b7280;">Con esto el taller podrá enviarte tus órdenes de servicio e inspecciones a este correo.</p>
        @endunless
        @unless ($cancelada)
        <p style="font-size:13px;color:#6b7280;margin-top:20px;">Si necesitas cambiar o cancelar tu cita, contacta directamente al taller.</p>
        @endunless
    </div>
    <p style="text-align:center;font-size:12px;color:#9ca3af;">Enviado por {{ $taller->nombre_comercial }} con Autonix</p>
</div>
</body>
</html>
