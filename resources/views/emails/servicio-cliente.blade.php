<!DOCTYPE html>
<html lang="es">
<body style="margin:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<div style="max-width:560px;margin:0 auto;padding:24px;">
    <div style="background:#fff;border-radius:12px;padding:28px;">
        <p>Hola <strong>{{ $cliente }}</strong>,</p>
        @switch($tipo)
            @case('listo')
                <p>¡Buenas noticias! Tu <strong>{{ $vehiculo }}</strong> está <strong>listo para recogerse</strong> en {{ $taller }}.</p>
                @if ($horario)<p>Horario de atención: {{ $horario }}</p>@endif
                @if ($domicilio)<p>Dirección: {{ $domicilio }}</p>@endif
                @break
            @case('inspeccion')
                <p>De parte de <strong>{{ $taller }}</strong>: te compartimos los resultados de la inspección técnica de tu <strong>{{ $vehiculo }}</strong>. Puedes revisar el reporte detallado en tu expediente digital.</p>
                @break
            @case('cotizacion')
                <p>Somos de <strong>{{ $taller }}</strong>. Te compartimos el estatus actualizado y el presupuesto de tu <strong>{{ $vehiculo }}</strong>. Puedes revisarlo en el enlace seguro de abajo.</p>
                @break
            @default
                <p>Bienvenido a <strong>{{ $taller }}</strong>. Hemos recibido tu <strong>{{ $vehiculo }}</strong>. En el enlace de abajo podrás ver el seguimiento en tiempo real de tu servicio, tus inspecciones, cotizaciones y el historial de tu auto.</p>
        @endswitch
        <p style="margin-top:20px;"><a href="{{ $enlace }}" style="display:inline-block;background:#1f2937;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:bold;">Ver mi expediente</a></p>
        <p style="font-size:12px;color:#6b7280;">Quedamos a tu disposición por cualquier duda.</p>
    </div>
    <p style="text-align:center;font-size:12px;color:#9ca3af;">Enviado por {{ $taller }} con Autonix</p>
</div>
</body>
</html>
