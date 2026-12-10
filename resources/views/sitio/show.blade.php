<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $taller->nombre_comercial }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit((string) $taller->sitio_descripcion, 150) }}">
    @if ($logo)<link rel="icon" href="{{ $logo }}">@endif
    <script src="https://cdn.tailwindcss.com"></script>
    <style>:root { --c: {{ $color }}; }</style>
    @livewireStyles
</head>
<body class="bg-gray-50 font-sans text-gray-800 antialiased">

{{-- Portada --}}
<header class="relative text-white" style="background: var(--c)">
    @if ($portada)<img src="{{ $portada }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-40">@endif
    <div class="relative mx-auto flex max-w-5xl flex-col items-center gap-4 px-4 py-14 text-center">
        @if ($logo)<img src="{{ $logo }}" alt="Logo {{ $taller->nombre_comercial }}" class="h-24 w-24 rounded-2xl bg-white object-contain p-2 shadow-lg">@endif
        <h1 class="text-3xl font-extrabold md:text-4xl">{{ $taller->nombre_comercial }}</h1>
        @if ($taller->sitio_descripcion)<p class="max-w-2xl text-base text-white/90">{{ $taller->sitio_descripcion }}</p>@endif
        @if ($estado['known'])
            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $estado['open'] ? 'bg-emerald-500' : 'bg-gray-700' }}">
                {{ $estado['open'] ? 'Abierto ahora' : 'Cerrado ahora' }} · {{ $estado['today'] }}
            </span>
        @endif
        <div class="flex flex-wrap justify-center gap-3">
            @if ($usaCalendario)<a href="#agendar" class="rounded-xl bg-white px-6 py-3 font-bold shadow" style="color: var(--c)">📅 Agendar cita</a>@endif
            @if ($whatsappUrl)<a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="rounded-xl bg-emerald-500 px-6 py-3 font-bold text-white shadow">WhatsApp</a>@endif
        </div>
    </div>
</header>

<main class="mx-auto max-w-5xl space-y-12 px-4 py-10">

    {{-- Servicios --}}
    @if ($servicios->isNotEmpty())
        <section>
            <h2 class="mb-4 text-2xl font-bold">Servicios</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($servicios as $s)
                    <article class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
                        @if ($s['imagen'])<img src="{{ $s['imagen'] }}" alt="{{ $s['nombre'] }}" loading="lazy" class="h-40 w-full object-cover">@endif
                        <div class="p-4">
                            <h3 class="font-bold">{{ $s['nombre'] }}</h3>
                            @if ($s['descripcion'])<p class="mt-1 text-sm text-gray-600">{{ $s['descripcion'] }}</p>@endif
                            <p class="mt-2 text-sm text-gray-500">
                                @if ($s['precio'])<span class="font-semibold text-gray-800">{{ $s['precio'] }}</span> · @endif
                                {{ $s['duracion'] ? "~{$s['duracion']} min" : 'Duración por definir tras diagnóstico' }}
                            </p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Calendario --}}
    @if ($usaCalendario)
        <section class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
            <h2 class="mb-4 text-2xl font-bold">Agenda tu cita</h2>
            <livewire:sitio.agendar-cita :taller-id="$taller->id" />
        </section>
    @endif

    {{-- Galería --}}
    @if (count($galeria))
        <section>
            <h2 class="mb-4 text-2xl font-bold">Galería</h2>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                @foreach ($galeria as $foto)<img src="{{ $foto }}" alt="" loading="lazy" class="aspect-square w-full rounded-xl object-cover">@endforeach
            </div>
        </section>
    @endif

    {{-- Contacto, horario y mapa --}}
    <section class="grid gap-6 md:grid-cols-2">
        <div class="space-y-4 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
            <h2 class="text-2xl font-bold">Contacto</h2>
            @if ($taller->domicilio)<p>📍 {{ $taller->domicilio }}</p>@endif
            @if ($taller->telefono)<p>📞 <a href="tel:{{ preg_replace('/[^0-9+]/', '', $taller->telefono) }}" class="underline">{{ $taller->telefono }}</a></p>@endif
            @if ($horarioTexto)<p>🕒 {{ $horarioTexto }}</p>@endif
            @if ($horarioTexto === null)
                <ul class="space-y-1 text-sm">
                    @foreach ($horarios as $dia => $texto)
                        <li class="flex justify-between"><span class="font-semibold">{{ ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'][$dia] }}</span><span>{{ $texto }}</span></li>
                    @endforeach
                </ul>
            @endif
            @if ($redes)
                <div class="flex flex-wrap gap-2 pt-2">
                    @foreach ($redes as $red => $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="rounded-full border px-3 py-1 text-sm capitalize hover:bg-gray-100">{{ $red }}</a>
                    @endforeach
                </div>
            @endif
            @if ($mapaLink)<a href="{{ $mapaLink }}" target="_blank" rel="noopener noreferrer" class="inline-block text-sm font-semibold underline" style="color: var(--c)">Cómo llegar →</a>@endif
        </div>
        @if ($mapaEmbed)
            <iframe src="{{ $mapaEmbed }}" class="h-72 w-full rounded-2xl border-0 shadow-sm md:h-full" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Mapa"></iframe>
        @endif
    </section>
</main>

<footer class="py-8 text-center text-xs text-gray-400">Sitio creado con <a href="{{ url('/') }}" class="underline">Autonix</a></footer>

@livewireScripts
</body>
</html>
