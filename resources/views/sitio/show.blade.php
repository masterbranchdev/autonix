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

    // Imagen para "Nosotros" y cierre: se intenta variar respecto del hero cuando hay varias fotos.
    $fotos = array_values(array_unique(array_filter([$portada, ...$galeria, ...$servicios->pluck('imagen')->all()])));
    $imgNosotros = $fotos[1] ?? $fotos[0] ?? null;
    $imgCierre = $fotos[2] ?? $fotos[0] ?? null;

    // Descripción en bloques cortos: por párrafos; si es un solo bloque, por frases agrupadas de dos en dos.
    $bloques = [];
    if (filled($taller->sitio_descripcion)) {
        $bloques = array_values(array_filter(array_map('trim', preg_split('/\R+/u', (string) $taller->sitio_descripcion))));
        if (count($bloques) === 1 && mb_strlen($bloques[0]) > 160) {
            $frases = preg_split('/(?<=[.!?])\s+/u', $bloques[0], -1, PREG_SPLIT_NO_EMPTY);
            $bloques = array_map(fn (array $par): string => implode(' ', $par), array_chunk($frases, 2));
        }
    }
    $tieneNosotros = $bloques !== [];

    $tieneContacto = $taller->domicilio || $taller->telefono || $whatsappUrl || $horarioTexto || $semanal !== [] || $redes || $mapaEmbed;

    $nav = array_filter([
        ['#inicio', 'Inicio', true],
        ['#servicios', 'Servicios', $servicios->isNotEmpty()],
        ['#nosotros', 'Nosotros', $tieneNosotros],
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
    <script>document.documentElement.className = 'js'</script>
    @vite(['resources/css/sitio.css', 'resources/js/sitio.js'])
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @livewireStyles
</head>
<body class="sx"
      style="--accent: {{ $tema['base'] }}; --accent-l: {{ $tema['claro'] }}; --accent-d: {{ $tema['oscuro'] }}; --on-accent-l: {{ $tema['sobre'] }}; --accent-rgb: {{ $tema['rgb'] }}">

<a class="sx-skip" href="#contenido">Saltar al contenido</a>

{{-- ───────────── Navegación ───────────── --}}
<header class="sx-nav" data-nav>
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
    <section id="inicio" class="sx-hero sx-dark" data-hero>
        @if ($heroImagen)
            <div class="sx-hero__media" data-scrub="top">
                <div class="sx-hero__px"><img src="{{ $heroImagen }}" alt="" fetchpriority="high" decoding="async"></div>
            </div>
        @else
            <div class="sx-hero__fallback" aria-hidden="true"><span></span></div>
        @endif
        <div class="sx-hero__shade" aria-hidden="true"></div>

        <div class="sx-wrap sx-hero__inner">
            <p class="sx-eyebrow" data-reveal style="--d: .15s">
                @if ($estado['known'])
                    <span class="sx-dot {{ $estado['open'] ? 'is-open' : '' }}" aria-hidden="true"></span>
                    <span>{{ $estado['open'] ? 'Abierto ahora' : 'Cerrado ahora' }}</span><span class="sx-sep" aria-hidden="true"></span>
                @endif
                <span>{{ $nombre }}</span>
            </p>

            <x-sitio.mask tag="h1" class="sx-display" text="Precisión en cada servicio. [[Confianza en cada kilómetro.]]" :delay="250" />

            <p class="sx-lede" data-reveal style="--d: .75s">Mantenimiento y reparación automotriz con la calidad que tu vehículo merece.</p>

            <div class="sx-actions" data-reveal style="--d: .9s">
                <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif class="sx-btn">
                    <span>{{ $cta['label'] }}</span><x-sitio.icon name="arrow" />
                </a>
                @if ($servicios->isNotEmpty())
                    <a href="#servicios" class="sx-btn sx-btn--ghost"><span>Explorar servicios</span></a>
                @elseif ($mapaLink)
                    <a href="#contacto" class="sx-btn sx-btn--ghost"><span>Cómo llegar</span></a>
                @endif
            </div>
        </div>

        <a href="#confianza" class="sx-scrollcue" aria-label="Desplazarse hacia abajo" data-reveal style="--d: 1.3s">
            <span>Desliza</span><i aria-hidden="true"></i>
        </a>
    </section>

    {{-- ───────────── Franja de confianza ───────────── --}}
    <section id="confianza" class="sx-trust sx-light" aria-label="Lo que ofrecemos">
        <ul class="sx-wrap sx-trust__list">
            @foreach ([
                ['wrench', 'Mantenimiento preventivo', 'Cuida tu vehículo antes de que falle.'],
                ['gauge', 'Diagnóstico automotriz', 'Identificamos la causa antes de reparar.'],
                ['user', 'Atención personalizada', 'Trato directo y claro en cada visita.'],
                ['shield', 'Seguridad y confianza', 'Tu vehículo y tu tranquilidad, primero.'],
            ] as $k => [$icono, $titulo, $texto])
                <li data-reveal style="--d: {{ $k * 0.08 }}s">
                    <x-sitio.icon :name="$icono" class="sx-i sx-i--lg" />
                    <h2>{{ $titulo }}</h2>
                    <p>{{ $texto }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- ───────────── Catálogo de servicios ───────────── --}}
    @if ($servicios->isNotEmpty())
        @php $destacado = $servicios->count() <= 4; @endphp
        <section id="servicios" class="sx-services sx-dark">
            <div class="sx-wrap">
                <header class="sx-head">
                    <p class="sx-kicker" data-reveal>Servicios</p>
                    <x-sitio.mask class="sx-h2" text="Lo que hacemos, [[hecho con precisión.]]" />
                    <p class="sx-head__note" data-reveal style="--d: .2s">
                        {{ $servicios->count() }} {{ $servicios->count() === 1 ? 'servicio disponible' : 'servicios disponibles' }}.
                        Consulta el detalle o agenda directamente el que necesitas.
                    </p>
                </header>

                <div class="{{ $destacado ? 'sx-features' : 'sx-grid' }}">
                    @foreach ($servicios as $n => $s)
                        @php
                            $extracto = Str::limit(preg_replace('/\s+/u', ' ', (string) $s['descripcion']), $destacado ? 220 : 130);
                            $agendar = $usaCalendario && $s['agendable'];
                            $indice = str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT);
                        @endphp
                        <article class="{{ $destacado ? 'sx-feature' : 'sx-tile' }}" data-reveal style="--d: {{ $destacado ? 0 : ($n % 3) * 0.1 }}s">
                            <div class="sx-media" data-scrub>
                                @if ($s['imagen'])
                                    <div class="sx-px"><img src="{{ $s['imagen'] }}" alt="{{ $s['nombre'] }}" loading="lazy" decoding="async"></div>
                                @else
                                    <div class="sx-media__empty" aria-hidden="true"><x-sitio.icon name="car" class="sx-i sx-i--xl" /><span>{{ $indice }}</span></div>
                                @endif
                            </div>
                            <div class="sx-svc">
                                <span class="sx-svc__n" aria-hidden="true">{{ $indice }}</span>
                                <h3 class="sx-svc__title">{{ $s['nombre'] }}</h3>
                                @if ($extracto !== '')<p class="sx-svc__text">{{ $extracto }}</p>@endif
                                <div class="sx-svc__meta">
                                    @if ($s['precio'])<span class="sx-price">{{ $s['precio'] }}</span>@endif
                                    <span class="sx-dur"><x-sitio.icon name="clock" />{{ $s['duracion'] ? "~{$s['duracion']} min" : 'Duración por definir tras diagnóstico' }}</span>
                                </div>
                                <div class="sx-svc__actions">
                                    @if ($agendar)
                                        <button type="button" class="sx-btn sx-btn--sm" data-agendar="{{ $s['id'] }}"><span>Agendar</span><x-sitio.icon name="arrow" /></button>
                                    @endif
                                    <button type="button" class="sx-textbtn sx-link" data-detalle="{{ $n }}" aria-haspopup="dialog">Ver detalles</button>
                                </div>
                            </div>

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
                                    @if (filled($s['descripcion']))<div class="sx-modal__text">{!! nl2br(e($s['descripcion'])) !!}</div>@endif
                                    @if ($agendar)
                                        <button type="button" class="sx-btn" data-agendar="{{ $s['id'] }}"><span>Agendar este servicio</span><x-sitio.icon name="arrow" /></button>
                                    @endif
                                </div>
                            </template>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ───────────── Nosotros ───────────── --}}
    @if ($tieneNosotros)
        <section id="nosotros" class="sx-about sx-light" data-scrub>
            <div class="sx-wrap sx-about__grid">
                <div class="sx-about__media">
                    @if ($imgNosotros)
                        <div class="sx-about__frame"><img src="{{ $imgNosotros }}" alt="" loading="lazy" decoding="async"></div>
                    @else
                        <div class="sx-about__frame sx-about__frame--empty" aria-hidden="true">
                            @if ($logo)<img src="{{ $logo }}" alt="" class="sx-about__logo">@else<x-sitio.icon name="car" class="sx-i sx-i--xl" />@endif
                        </div>
                    @endif
                </div>
                <div class="sx-about__copy">
                    <p class="sx-kicker" data-reveal>Nosotros</p>
                    <x-sitio.mask class="sx-h2" :text="'Conoce [['.$nombre.'.]]'" />
                    <p class="sx-lead" data-reveal>{{ $bloques[0] }}</p>
                    @if (count($bloques) > 1)
                        <div class="sx-about__blocks">
                            @foreach (array_slice($bloques, 1, 6) as $k => $bloque)
                                <p data-reveal style="--d: {{ ($k % 2) * 0.1 }}s"><b aria-hidden="true">{{ str_pad((string) ($k + 2), 2, '0', STR_PAD_LEFT) }}</b>{{ $bloque }}</p>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- ───────────── Galería ───────────── --}}
    @if (count($galeria) > 1)
        <section id="galeria" class="sx-gallery sx-dark" aria-label="Galería">
            <div class="sx-wrap">
                <header class="sx-head sx-head--row">
                    <x-sitio.mask class="sx-h2" text="El taller, [[por dentro.]]" />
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
    <section class="sx-close sx-dark" data-scrub aria-labelledby="sx-close-title">
        @if ($imgCierre)
            <div class="sx-close__media" aria-hidden="true"><div class="sx-close__px"><img src="{{ $imgCierre }}" alt="" loading="lazy" decoding="async"></div></div>
        @endif
        <div class="sx-close__shade" aria-hidden="true"></div>
        <div class="sx-wrap sx-close__inner">
            <x-sitio.mask tag="h2" id="sx-close-title" class="sx-display sx-display--md" text="Tu vehículo merece estar en las [[mejores manos.]]" />
            <p class="sx-lede" data-reveal>
                {{ $usaCalendario ? 'Reserva tu próximo servicio y conduce con tranquilidad.' : 'Escríbenos o visítanos y conduce con tranquilidad.' }}
            </p>
            <div class="sx-actions" data-reveal style="--d: .15s">
                <a href="{{ $cta['href'] }}" @if ($cta['externo']) target="_blank" rel="noopener" @endif class="sx-btn sx-btn--lg">
                    <span>{{ $cta['label'] }}</span><x-sitio.icon name="arrow" />
                </a>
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
