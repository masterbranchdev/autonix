@php
    use Illuminate\Support\Str;

    $nombre = $taller->nombre_comercial;
    $dias = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 0 => 'Domingo'];
    $hoy = now()->dayOfWeek;
    $telefonoLimpio = $taller->telefono ? preg_replace('/[^0-9+]/', '', $taller->telefono) : null;

    // CTA principal según lo que el taller tiene configurado: calendario → WhatsApp → teléfono → contacto.
    $cta = match (true) {
        $usaCalendario => ['href' => '#agendar', 'label' => 'Agendar mi cita', 'externo' => false],
        $whatsappUrl !== null => ['href' => $whatsappUrl, 'label' => 'Escríbenos por WhatsApp', 'externo' => true],
        $telefonoLimpio !== null => ['href' => 'tel:'.$telefonoLimpio, 'label' => 'Llamar al taller', 'externo' => false],
        default => ['href' => '#contacto', 'label' => 'Contáctanos', 'externo' => false],
    };

    $tieneContacto = $taller->domicilio || $taller->telefono || $whatsappUrl || $horarioTexto || $semanal !== [] || $redes || $mapaEmbed;

    $nav = array_filter([
        ['#inicio', 'Inicio', true],
        ['#servicios', 'Servicios', $servicios->isNotEmpty()],
        ['#galeria', 'Galería', count($galeria) > 1],
        ['#contacto', 'Contacto', (bool) $tieneContacto],
    ], fn (array $i): bool => $i[2]);

    $descripcionSeo = filled($taller->sitio_descripcion)
        ? Str::limit(preg_replace('/\s+/u', ' ', (string) $taller->sitio_descripcion), 155)
        : "Mantenimiento y reparación automotriz en {$nombre}. Consulta servicios, horarios y agenda tu cita en línea.";
    $imagenOg = $heroImagen ?? $logo;

    $ld = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'AutoRepair',
        'name' => $nombre,
        'description' => $descripcionSeo,
        'url' => url()->current(),
        'image' => $imagenOg,
        'logo' => $logo,
        'telephone' => $taller->telefono ?: null,
        'address' => $taller->domicilio ? ['@type' => 'PostalAddress', 'streetAddress' => $taller->domicilio] : null,
        'sameAs' => $redes ? array_values($redes) : null,
        'openingHoursSpecification' => $semanal !== [] ? array_map(fn (array $r): array => [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][$r['weekday']],
            'opens' => $r['start'],
            'closes' => $r['end'],
        ], $semanal) : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="es" class="no-js">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $nombre }} · Taller automotriz</title>
    <meta name="description" content="{{ $descripcionSeo }}">
    <meta name="theme-color" content="#0a0b0d">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $nombre }}">
    <meta property="og:title" content="{{ $nombre }} · Taller automotriz">
    <meta property="og:description" content="{{ $descripcionSeo }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:locale" content="es_MX">
    <meta name="twitter:card" content="{{ $imagenOg ? 'summary_large_image' : 'summary' }}">
    @if ($imagenOg)
        <meta property="og:image" content="{{ $imagenOg }}">
        <meta name="twitter:image" content="{{ $imagenOg }}">
    @endif
    @if ($logo)<link rel="icon" href="{{ $logo }}">@endif
    @if ($heroImagen)<link rel="preload" as="image" href="{{ $heroImagen }}" fetchpriority="high">@endif
    <meta name="color-scheme" content="dark">
    {{-- Crítico: el inicio siempre abre oscuro, aunque el CSS tarde o venga de caché viejo. --}}
    <style>html,body{background:#060708;color:#f3f1ec}.sx-hero{background:#060708;color:#f3f1ec}</style>
    <script>document.documentElement.className = 'js'</script>
    @vite(['resources/css/sitio.css', 'resources/js/sitio.js'])
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @livewireStyles
</head>
<body class="sx"
      style="--accent: {{ $tema['base'] }}; --accent-l: {{ $tema['claro'] }}; --accent-d: {{ $tema['oscuro'] }}; --on-accent-l: {{ $tema['sobre'] }}; --accent-rgb: {{ $tema['rgb'] }}">

<a class="sx-skip" href="#contenido">Saltar al contenido</a>

{{-- ───────────── Navegación ───────────── --}}
<header class="sx-nav sx-nav--light" data-nav>
    <div class="sx-nav__bar sx-wrap">
        <a href="#inicio" class="sx-brand" aria-label="{{ $nombre }}, ir al inicio">
            @if ($logo)<img src="{{ $logo }}" alt="" class="sx-brand__logo" width="40" height="40" decoding="async">@endif
            <span class="sx-brand__name">{{ $nombre }}</span>
        </a>

        <nav class="sx-nav__links" aria-label="Principal">
            @foreach ($nav as [$href, $label])
                <a href="{{ $href }}" class="sx-link">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="sx-nav__end">
            <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif class="sx-btn sx-btn--sm sx-nav__cta">
                <span>{{ $cta['label'] }}</span>
            </a>
            <button type="button" class="sx-burger" data-menu-toggle aria-expanded="false" aria-controls="sx-menu" aria-label="Abrir menú">
                <span></span><span></span>
            </button>
        </div>
    </div>
    <div class="sx-nav__progress" aria-hidden="true"></div>
</header>

{{-- Menú móvil --}}
<div class="sx-menu" id="sx-menu" data-menu inert>
    <nav class="sx-menu__nav" aria-label="Menú móvil">
        @foreach ($nav as $n => [$href, $label])
            <a href="{{ $href }}" data-menu-link style="--i: {{ $n }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div class="sx-menu__foot">
        <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif data-menu-link class="sx-btn sx-btn--block">
            <span>{{ $cta['label'] }}</span><x-sitio.icon name="arrow" />
        </a>
        @if ($taller->telefono)<a href="tel:{{ $telefonoLimpio }}" class="sx-menu__tel">{{ $taller->telefono }}</a>@endif
    </div>
</div>

<main id="contenido">

    {{-- ───────────── Hero ───────────── --}}
    <section id="inicio" class="sx-hero sx-dark {{ $heroImagen ? '' : 'sx-hero--solo' }}" data-hero>
        <div class="sx-wrap sx-hero__inner">
            <div class="sx-hero__copy">
                @if ($estado['known'])
                    <p class="sx-status" data-reveal style="--d: .1s">
                        <span class="sx-dot {{ $estado['open'] ? 'is-open' : '' }}" aria-hidden="true"></span>
                        <b>{{ $estado['open'] ? 'Abierto ahora' : 'Cerrado ahora' }}</b><span class="sx-sep" aria-hidden="true"></span>{{ $estado['today'] }}
                    </p>
                @endif

                <x-sitio.mask tag="h1" class="sx-display" :text="$nombre" :delay="200" />

                <p class="sx-lede" data-reveal style="--d: .5s">
                    {{ filled($taller->sitio_descripcion) ? $taller->sitio_descripcion : 'Mantenimiento y reparación automotriz con la calidad que tu vehículo merece.' }}
                </p>

                <div class="sx-actions" data-reveal style="--d: .65s">
                    <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif class="sx-btn">
                        <span>{{ $cta['label'] }}</span><x-sitio.icon name="arrow" />
                    </a>
                    @if ($servicios->isNotEmpty())
                        <a href="#servicios" class="sx-btn sx-btn--ghost"><span>Ver servicios</span></a>
                    @elseif ($mapaLink)
                        <a href="#contacto" class="sx-btn sx-btn--ghost"><span>Cómo llegar</span></a>
                    @endif
                </div>

                @if ($redes)
                    <ul class="sx-social sx-social--pills" aria-label="Redes sociales" data-reveal style="--d: .8s">
                        @foreach ($redes as $red => $url)
                            <li><a href="{{ $url }}" target="_blank" rel="noopener noreferrer"><x-sitio.icon :name="$red" /><span>{{ ucfirst(str_replace('_', ' ', $red)) }}</span></a></li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($heroImagen)
                <div class="sx-hero__visual" data-reveal style="--d: .3s">
                    <img src="{{ $heroImagen }}" alt="{{ $nombre }}" fetchpriority="high" decoding="async">
                </div>
            @endif
        </div>
    </section>

    {{-- ───────────── Datos rápidos ───────────── --}}
    @if (($estado['known'] ?? false) || $taller->domicilio || $taller->telefono)
        <section id="confianza" class="sx-light sx-factsbar" aria-label="Datos de contacto">
            <div class="sx-wrap sx-factsbar__list">
                @if ($estado['known'])
                    <div class="sx-fact" data-reveal>
                        <span class="sx-fact__ic"><x-sitio.icon name="clock" /></span>
                        <div><b>{{ $estado['open'] ? 'Abierto ahora' : 'Cerrado ahora' }}</b><small>{{ $estado['today'] }}</small></div>
                    </div>
                @endif
                @if ($taller->domicilio)
                    <div class="sx-fact" data-reveal style="--d: .08s">
                        <span class="sx-fact__ic"><x-sitio.icon name="pin" /></span>
                        <div><b>{{ $taller->domicilio }}</b><small>Dirección</small></div>
                    </div>
                @endif
                @if ($taller->telefono)
                    <a class="sx-fact" href="tel:{{ $telefonoLimpio }}" data-reveal style="--d: .16s">
                        <span class="sx-fact__ic"><x-sitio.icon name="phone" /></span>
                        <div><b>{{ $taller->telefono }}</b><small>Llamar</small></div>
                    </a>
                @endif
            </div>
        </section>
    @endif

    {{-- ───────────── Catálogo de servicios ───────────── --}}
    @if ($servicios->isNotEmpty())
        <section id="servicios" class="sx-services sx-light">
            <div class="sx-wrap">
                <header class="sx-head">
                    <p class="sx-kicker" data-reveal>Lo que hacemos</p>
                    <x-sitio.mask class="sx-h2" text="Servicios" />
                </header>

                <div class="sx-list" data-reveal>
                    @foreach ($servicios as $n => $s)
                        @php
                            $extracto = Str::limit(preg_replace('/\s+/u', ' ', (string) $s['descripcion']), 160);
                            $agendar = $usaCalendario && $s['agendable'];
                            $indice = str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT);
                        @endphp
                        <article class="sx-row">
                            @if ($s['imagen'])
                                <img class="sx-row__img" src="{{ $s['imagen'] }}" alt="{{ $s['nombre'] }}" loading="lazy" decoding="async" width="72" height="72">
                            @endif
                            <div class="sx-row__txt">
                                <h3 class="sx-row__title">{{ $s['nombre'] }}</h3>
                                @if ($extracto !== '')<p class="sx-row__text">{{ $extracto }}</p>@endif
                                <div class="sx-row__meta">
                                    @if ($s['duracion'])<span class="sx-dur"><x-sitio.icon name="clock" />{{ $s['duracion'] }} min</span>@endif
                                    <button type="button" class="sx-textbtn sx-link" data-detalle="{{ $n }}" aria-haspopup="dialog">Ver detalles</button>
                                    @if ($agendar)
                                        <button type="button" class="sx-textbtn sx-link" data-agendar="{{ $s['id'] }}">Agendar</button>
                                    @endif
                                </div>
                            </div>
                            @if ($s['precio'] || $s['cupo_limitado'])
                                <div class="sx-row__side">
                                    @if ($s['precio'])<span class="sx-row__price">{{ $s['precio'] }}</span>@endif
                                    @if ($s['cupo_limitado'])<span class="sx-badge-cupo"><x-sitio.icon name="clock" />¡Cupo limitado! Agenda ya</span>@endif
                                </div>
                            @endif

                            <template data-svc="{{ $n }}">
                                <div class="sx-modal__media">
                                    @if ($s['imagen'])<img src="{{ $s['imagen'] }}" alt="{{ $s['nombre'] }}" decoding="async">
                                    @else<div class="sx-media__empty" aria-hidden="true"><x-sitio.icon name="car" class="sx-i sx-i--xl" /></div>@endif
                                </div>
                                <div class="sx-modal__body">
                                    <p class="sx-kicker">Servicio {{ $indice }}</p>
                                    <h3 id="sx-modal-title" class="sx-modal__title">{{ $s['nombre'] }}</h3>
                                    <div class="sx-svc__meta">
                                        @if ($s['precio'])<span class="sx-price">{{ $s['precio'] }}</span>@endif
                                        <span class="sx-dur"><x-sitio.icon name="clock" />{{ $s['duracion'] ? "~{$s['duracion']} min" : 'Duración por definir tras diagnóstico' }}</span>
                                    </div>
                                    @if ($s['cupo_limitado'])<span class="sx-badge-cupo"><x-sitio.icon name="clock" />¡Cupo limitado! Agenda ya</span>@endif
                                    @if (filled($s['descripcion']))<div class="sx-modal__text">{!! nl2br(e($s['descripcion'])) !!}</div>@endif
                                    @if ($agendar)
                                        <button type="button" class="sx-btn" data-agendar="{{ $s['id'] }}"><span>Agendar este servicio</span><x-sitio.icon name="arrow" /></button>
                                    @endif
                                </div>
                            </template>
                        </article>
                    @endforeach
                </div>

                <div class="sx-more" data-reveal>
                    <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif class="sx-btn"><span>{{ $cta['label'] }}</span><x-sitio.icon name="arrow" /></a>
                </div>
            </div>
        </section>
    @endif

    {{-- ───────────── Galería ───────────── --}}
    @if (count($galeria) > 1)
        <section id="galeria" class="sx-gallery sx-light" aria-label="Galería">
            <div class="sx-wrap">
                <header class="sx-head sx-head--row">
                    <x-sitio.mask class="sx-h2" text="Nuestro trabajo" />
                    <p class="sx-head__note" data-reveal>Desliza para ver más</p>
                </header>
            </div>
            <ul class="sx-strip" tabindex="0" aria-label="Fotografías del taller, desplázate horizontalmente">
                @foreach ($galeria as $k => $foto)
                    <li class="sx-strip__item sx-strip__item--{{ $k % 3 }}"><div class="sx-media"><img src="{{ $foto }}" alt="Fotografía {{ $k + 1 }} de {{ $nombre }}" loading="lazy" decoding="async"></div></li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ───────────── Agenda ───────────── --}}
    @if ($usaCalendario)
        <section id="agendar" class="sx-book sx-light" data-book>
            <div class="sx-wrap sx-book__grid">
                <div class="sx-book__intro">
                    <p class="sx-kicker" data-reveal>Reserva</p>
                    <x-sitio.mask class="sx-h2" text="Agenda tu cita, [[sin llamadas.]]" />
                    <p class="sx-book__lede" data-reveal>Elige el servicio, el día y la hora en que llegarás. Te confirmamos por correo.</p>
                    @if ($whatsappUrl)
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="sx-link sx-book__alt" data-reveal><x-sitio.icon name="whatsapp" /> Prefiero escribir por WhatsApp</a>
                    @endif
                </div>
                <div class="sx-book__panel" data-reveal style="--d: .1s">
                    <livewire:sitio.agendar-cita :taller-id="$taller->id" />
                </div>
            </div>
        </section>
    @endif

    {{-- ───────────── Contacto ───────────── --}}
    @if ($tieneContacto)
    <section id="contacto" class="sx-contact sx-dark">
        <div class="sx-wrap sx-contact__grid {{ $mapaEmbed ? '' : 'sx-contact__grid--solo' }}">
            <div class="sx-contact__info">
                <p class="sx-kicker" data-reveal>Ubicación y contacto</p>
                <x-sitio.mask class="sx-h2" text="Visítanos, [[te esperamos.]]" />

                @if ($estado['known'])
                    <p class="sx-status {{ $estado['open'] ? 'is-open' : '' }}" data-reveal>
                        <span class="sx-dot {{ $estado['open'] ? 'is-open' : '' }}" aria-hidden="true"></span>
                        <b>{{ $estado['open'] ? 'Abierto ahora' : 'Cerrado ahora' }}</b><span class="sx-sep" aria-hidden="true"></span>{{ $estado['today'] }}
                    </p>
                @endif

                <dl class="sx-facts">
                    @if ($taller->domicilio)
                        <div data-reveal>
                            <dt><x-sitio.icon name="pin" />Dirección</dt>
                            <dd>{{ $taller->domicilio }}</dd>
                        </div>
                    @endif
                    @if ($taller->telefono)
                        <div data-reveal>
                            <dt><x-sitio.icon name="phone" />Teléfono</dt>
                            <dd><a href="tel:{{ $telefonoLimpio }}" class="sx-link">{{ $taller->telefono }}</a></dd>
                        </div>
                    @endif
                    @if ($whatsappUrl)
                        <div data-reveal>
                            <dt><x-sitio.icon name="whatsapp" />WhatsApp</dt>
                            <dd><a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="sx-link">Enviar mensaje</a></dd>
                        </div>
                    @endif
                    @if ($horarioTexto || $semanal !== [])
                        <div data-reveal class="sx-facts__wide">
                            <dt><x-sitio.icon name="clock" />Horario</dt>
                            <dd>
                                @if ($horarioTexto)
                                    {{ $horarioTexto }}
                                @else
                                    <table class="sx-hours">
                                        <tbody>
                                        @foreach ($horarios as $dia => $texto)
                                            <tr @class(['is-today' => $dia === $hoy, 'is-closed' => $texto === 'Cerrado'])>
                                                <th scope="row">{{ $dias[$dia] }}</th><td>{{ $texto }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </dd>
                        </div>
                    @endif
                </dl>

                <div class="sx-contact__actions" data-reveal>
                    @if ($mapaLink)
                        <a href="{{ $mapaLink }}" target="_blank" rel="noopener noreferrer" class="sx-btn"><span>Cómo llegar</span><x-sitio.icon name="external" /></a>
                    @endif
                    @if ($redes)
                        <ul class="sx-social" aria-label="Redes sociales">
                            @foreach ($redes as $red => $url)
                                <li><a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ ucfirst($red) }}"><x-sitio.icon :name="$red" /></a></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            @if ($mapaEmbed)
                <div class="sx-map" data-reveal="clip">
                    <iframe src="{{ $mapaEmbed }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Mapa con la ubicación de {{ $nombre }}"></iframe>
                </div>
            @endif
        </div>
    </section>
    @endif

    {{-- ───────────── Cierre comercial ───────────── --}}
    <section class="sx-close sx-light" aria-labelledby="sx-close-title">
        <div class="sx-wrap">
            <div class="sx-close__card" data-reveal>
                <x-sitio.mask tag="h2" id="sx-close-title" class="sx-h2" text="Reserva tu próximo servicio" />
                <p class="sx-lede">
                    {{ $usaCalendario ? 'Elige tu horario en un minuto, sin llamadas ni esperas.' : 'Escríbenos o visítanos y conduce con tranquilidad.' }}
                </p>
                <div class="sx-actions">
                    <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif class="sx-btn sx-btn--lg">
                        <span>{{ $cta['label'] }}</span><x-sitio.icon name="arrow" />
                    </a>
                </div>
            </div>
        </div>
    </section>
</main>

{{-- ───────────── Footer ───────────── --}}
<footer class="sx-footer sx-dark">
    <div class="sx-wrap">
        <div class="sx-footer__top">
            <div class="sx-footer__id">
                <a href="#inicio" class="sx-brand">
                    @if ($logo)<img src="{{ $logo }}" alt="" class="sx-brand__logo" width="40" height="40" loading="lazy" decoding="async">@endif
                    <span class="sx-brand__name">{{ $nombre }}</span>
                </a>
                @if ($taller->domicilio)<p>{{ $taller->domicilio }}</p>@endif
            </div>
            <nav class="sx-footer__nav" aria-label="Secundaria">
                @foreach ($nav as [$href, $label])<a href="{{ $href }}" class="sx-link">{{ $label }}</a>@endforeach
                @if ($usaCalendario)<a href="#agendar" class="sx-link">Agendar cita</a>@endif
            </nav>
            <div class="sx-footer__contact">
                @if ($taller->telefono)<a href="tel:{{ $telefonoLimpio }}" class="sx-link">{{ $taller->telefono }}</a>@endif
                @if ($redes)
                    <ul class="sx-social" aria-label="Redes sociales">
                        @foreach ($redes as $red => $url)
                            <li><a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ ucfirst($red) }}"><x-sitio.icon :name="$red" /></a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
        <div class="sx-footer__base">
            <span>© {{ now()->year }} {{ $nombre }}</span>
            <a href="{{ url('https://autonix.com.mx') }}" class="sx-powered">Sitio creado con <b>Autonix</b></a>
        </div>
    </div>
</footer>

{{-- Barra de acción inferior (solo móvil) --}}
<div class="sx-dock" data-dock aria-hidden="true">
    <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif class="sx-btn sx-btn--block" tabindex="-1">
        <span>{{ $cta['label'] }}</span><x-sitio.icon name="arrow" />
    </a>
</div>

{{-- Detalle de servicio --}}
<dialog class="sx-modal" data-modal aria-labelledby="sx-modal-title">
    <button type="button" class="sx-modal__close" data-modal-close aria-label="Cerrar"><x-sitio.icon name="close" /></button>
    <div class="sx-modal__content" data-modal-content></div>
</dialog>

@livewireScripts
</body>
</html>
