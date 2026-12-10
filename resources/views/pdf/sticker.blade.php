@php
    $mes = fn ($d) => $d ? mb_strtoupper(str_replace('.', '', \Illuminate\Support\Carbon::parse($d)->locale('es')->translatedFormat('M')), 'UTF-8').'-'.\Illuminate\Support\Carbon::parse($d)->format('y') : '—';
    $km = fn ($n) => $n ? number_format($n) : '—';
    $fechaActual = $recordatorio->ordenServicio?->fecha_ingreso ?? $recordatorio->created_at;
    $tipo = $recordatorio->tipo_servicio ?: $recordatorio->motivo;
    $contacto = $taller->whatsapp_publico ?: $taller->telefono;

    $logoBase64 = null;
    if ($taller->logo_path) {
        try {
            $img = \Illuminate\Support\Facades\Storage::disk('s3')->get($taller->logo_path);
            $mime = \Illuminate\Support\Facades\Storage::disk('s3')->mimeType($taller->logo_path);
            $logoBase64 = 'data:'.$mime.';base64,'.base64_encode($img);
        } catch (\Exception $e) {}
    }
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; size: 255pt 397pt; }
    body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #111; }
    table { border-collapse: collapse; width: 100%; }
    td { padding: 0; }
    .titulo { background: #14213d; color: #fff; text-align: center; font-weight: bold; font-size: 13pt; padding: 6pt 6pt; line-height: 1.1; }
    .rojo { background: #d62839; color: #fff; font-weight: bold; font-size: 10pt; text-align: center; width: 38%; padding: 3pt; }
    .azul { background: #14213d; color: #fff; font-weight: bold; font-size: 9pt; text-align: center; width: 38%; padding: 3pt; }
    .dato { background: #fde8e8; padding: 2pt 8pt; font-size: 7pt; line-height: 1.1; }
    .dato b { font-size: 12pt; color: #14213d; }
    .sep { height: 4pt; line-height: 4pt; font-size: 0; background: #14213d; }
    .tipo { background: #fde8e8; font-size: 14pt; font-weight: bold; color: #14213d; text-align: center; padding: 4pt; line-height: 1.2; }
    .cta { background: #d62839; color: #fff; text-align: center; font-weight: bold; font-size: 10pt; padding: 4pt; }
    .pie { text-align: center; padding: 4pt 6pt; font-size: 9pt; page-break-inside: avoid; }
    .pie .nombre { font-weight: bold; font-size: 10pt; color: #14213d; }
    .pie .tel { font-weight: bold; font-size: 13pt; margin-top: 2pt; }
</style>
</head>
<body>
<div class="titulo">RECORDATORIO DE TU<br>PRÓXIMO SERVICIO</div>

<table>
    <tr>
        <td class="rojo" rowspan="2">Servicio<br>Actual</td>
        <td class="dato">FECHA:<br><b>{{ $mes($fechaActual) }}</b></td>
    </tr>
    <tr><td class="dato">KM:<br><b>{{ $km($recordatorio->km_servicio) }}</b></td></tr>
    <tr><td colspan="2" class="sep"></td></tr>
    <tr>
        <td class="rojo" rowspan="2">Próximo<br>Servicio</td>
        <td class="dato">FECHA:<br><b>{{ $mes($recordatorio->fecha_programada) }}</b></td>
    </tr>
    <tr><td class="dato">KM:<br><b>{{ $km($recordatorio->km_proximo) }}</b></td></tr>
    <tr>
        <td class="azul">Tipo de<br>servicio:</td>
        <td class="tipo">{{ mb_strtoupper((string) $tipo, 'UTF-8') }}</td>
    </tr>
</table>

<div class="cta">AGENDA TU PRÓXIMA CITA</div>

<div class="pie">
    @if($logoBase64)
        <img src="{{ $logoBase64 }}" style="max-height: 34pt; max-width: 150pt;"><br>
    @endif
    <div class="nombre">{{ $taller->nombre_comercial }}</div>
    @if($contacto)
        <div class="tel">{{ $contacto }}</div>
    @endif
</div>
</body>
</html>
