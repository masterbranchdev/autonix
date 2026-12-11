<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\Cita;
use App\Models\Taller;
use App\Services\Messaging\Zernio\ZernioService;
use App\Services\Sitio\Disponibilidad;
use App\Services\Sitio\MapEmbed;
use App\Services\Sitio\SitioHorario;
use App\Services\Sitio\SitioPerfil;
use App\Services\Sitio\SitioTema;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Página pública del taller en {slug}.{dominio} (subdominio). No expone nada privado: solo lo que el taller publica (perfil, servicios visibles,
 * horario, contacto). El calendario de citas es un componente Livewire que solo recibe horas libres, nunca datos de clientes.
 */
class SitioController extends Controller
{
    /** Nomenclatura anterior /t/{slug}: redirige al subdominio del taller. */
    public function redirigir(string $slug): RedirectResponse
    {
        $taller = Taller::query()->where('slug', $slug)->first();

        abort_unless($taller !== null && $taller->sitioVisible(), 404);

        return redirect()->away($taller->sitioUrl(), 301);
    }

    public function show(string $slug): View
    {
        $taller = Taller::query()->where('slug', $slug)->first();

        abort_unless($taller !== null && $taller->sitioVisible(), 404);

        $semanal = SitioHorario::semanal($taller);
        $agenda = new Disponibilidad($taller);
        $whatsapp = ZernioService::normalizePhone($taller->whatsapp_publico);
        $mapa = $this->mapa($taller);

        $servicios = Articulo::query()
            ->where('taller_id', $taller->getKey())
            ->where('tipo', 'Servicio')
            ->where('visible_en_sitio', true)
            ->orderBy('orden_sitio')
            ->orderBy('nombre')
            ->limit(60)
            ->get()
            ->map(fn (Articulo $a): array => [
                'id' => (int) $a->getKey(),
                'agendable' => (bool) $a->agendable,
                'cupo_limitado' => (bool) $a->agendable && ! $a->confirmacion_automatica,
                'nombre' => (string) $a->nombre,
                'descripcion' => filled($a->descripcion) ? (string) $a->descripcion : null,
                'precio' => match (true) {
                    $a->precio === null => null,
                    (float) $a->precio <= 0 => '¡Sin costo!',
                    default => ($a->precio_desde ? 'Desde ' : '').'$'.number_format((float) $a->precio, (float) $a->precio == floor((float) $a->precio) ? 0 : 2),
                },
                'duracion' => $a->duracion_minutos ? (int) $a->duracion_minutos : null,
                'imagen' => SitioPerfil::url($a->imagen),
            ]);

        // Calendario si el taller lo permite y tiene horario; WhatsApp si lo permite y tiene número.
        $usaCalendario = $agenda->habilitada();
        $usaWhatsapp = $whatsapp !== null && in_array($taller->agenda_modo, ['whatsapp', 'ambos'], true)
            || ($whatsapp !== null && ! $usaCalendario);

        $color = SitioPerfil::color($taller);
        $portada = SitioPerfil::url($taller->sitio_portada);
        $galeria = array_values(array_filter(array_map(SitioPerfil::url(...), array_slice((array) $taller->sitio_galeria, 0, SitioPerfil::MAX_GALERIA))));
        $logo = SitioPerfil::url($taller->logo_path);

        return view('sitio.show', [
            'taller' => $taller,
            'color' => $color,
            'tema' => SitioTema::tokens($color),
            'logo' => $logo,
            'portada' => $portada,
            // Imagen protagonista: portada → primera foto de galería → primer servicio con foto. Sin fotos, el hero usa un fondo gráfico.
            'heroImagen' => $portada ?? $galeria[0] ?? $servicios->firstWhere('imagen', '!=', null)['imagen'] ?? null,
            'galeria' => $galeria,
            'semanal' => $semanal,
            'redes' => SitioPerfil::redes($taller),
            'servicios' => $servicios,
            'horarios' => SitioHorario::etiquetas($semanal),
            'horarioTexto' => $semanal === [] ? $taller->horario_atencion : null,
            'estado' => SitioHorario::estado($semanal, CarbonImmutable::now()),
            'mapaEmbed' => $mapa['embed'],
            'mapaLink' => $mapa['link'],
            'usaCalendario' => $usaCalendario,
            'whatsappUrl' => $usaWhatsapp
                ? 'https://wa.me/'.$whatsapp.'?text='.rawurlencode("Hola, quiero agendar una cita en {$taller->nombre_comercial}.")
                : null,
        ]);
    }

    /** Enlace firmado del correo: marca el correo de la cita como verificado (puede copiarlo al cliente al completar la cita). */
    public function verificarCorreo(Cita $cita): View
    {
        if ($cita->correo_verificado_at === null) {
            $cita->update(['correo_verificado_at' => now()]);
        }

        $cita->aplicarCorreoAlCliente();

        return view('sitio.correo-verificado', ['taller' => $cita->taller]);
    }

    /** @return array{embed: ?string, link: ?string} */
    private function mapa(Taller $taller): array
    {
        $url = $taller->sitio_maps_url;
        $consulta = filled($taller->domicilio) ? trim((string) $taller->domicilio) : null;
        $lugar = MapEmbed::placeFromLink($url);

        return [
            'embed' => $lugar !== null
                ? MapEmbed::embedUrl($lugar['name'], $lugar['coordinates'])
                : ($consulta !== null ? MapEmbed::embedUrl($consulta, null) : null),
            'link' => SitioPerfil::isSocialUrl('google_maps', $url)
                ? $url
                : ($consulta !== null ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($consulta) : null),
        ];
    }
}
