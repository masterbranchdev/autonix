@php
    $esDx = $servicio === 'dx';
    $elegido = $esDx ? null : $servicios->firstWhere('id', (int) $servicio);
    $etiquetaServicio = $esDx ? 'Diagnóstico' : ($elegido?->nombre ?? '');
    $diaElegido = \Carbon\CarbonImmutable::canBeCreatedFromFormat($fecha, '!Y-m-d') ? \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $fecha)->locale('es') : null;
    $hoyStr = \Carbon\CarbonImmutable::today()->toDateString();

    // Paso actual: 1 servicio · 2 día · 3 hora · 4 datos
    $paso = match (true) {
        $servicio === '' => 1,
        $fecha === '' => 2,
        $hora === '' => 3,
        default => 4,
    };
    $pasos = ['Servicio', 'Día', 'Hora', 'Datos'];
@endphp
<div class="sx-form" x-data>
    {{-- Barra de carga fina mientras Livewire trabaja --}}
    <div class="sx-form__bar" wire:loading.delay.short aria-hidden="true"></div>

    @if ($agendada)
        <div class="sx-done" role="status" x-init="sxStep($el)">
            <svg class="sx-done__mark" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24" /><path d="M15 27l8 8 14-16" /></svg>
            <h3>{{ $confirmada ? '¡Cita confirmada!' : '¡Solicitud enviada!' }}</h3>
            <p class="sx-done__when">{{ $resumen }}</p>
            <p>
                @if ($confirmada)
                    Tu cita quedó confirmada. Te esperamos con tu vehículo.
                @else
                    El taller confirmará tu cita contigo; te enviamos un correo con los detalles.
                @endif
            </p>
            <p class="sx-note">La cita corresponde al ingreso de tu vehículo; el tiempo de reparación se confirma tras el diagnóstico.</p>
        </div>
    @else
        {{-- Indicador de progreso --}}
        <ol class="sx-steps" aria-label="Progreso de tu cita">
            @foreach ($pasos as $i => $etiqueta)
                @php $n = $i + 1; @endphp
                <li @class(['is-done' => $n < $paso, 'is-current' => $n === $paso]) @if ($n === $paso) aria-current="step" @endif>
                    <span class="sx-steps__dot">@if ($n < $paso)<x-sitio.icon name="check" />@else{{ $n }}@endif</span>
                    <span class="sx-steps__label">{{ $etiqueta }}</span>
                </li>
            @endforeach
        </ol>

        {{-- 1 · Servicio --}}
        <fieldset class="sx-step">
            <legend>¿Qué necesitas?</legend>

            @if ($servicio !== '')
                <div class="sx-picked">
                    <span class="sx-picked__icon"><x-sitio.icon name="check" /></span>
                    <span class="sx-picked__text">
                        <b>{{ $etiquetaServicio }}</b>
                        @if ($elegido?->duracion_minutos)<small>~{{ $elegido->duracion_minutos }} min</small>@endif
                    </span>
                    <button type="button" class="sx-textbtn sx-link" wire:click="$set('servicio', '')">Cambiar</button>
                </div>
            @else
                <div class="sx-options" role="radiogroup">
                    @foreach ($servicios as $s)
                        <label class="sx-opt">
                            <input type="radio" wire:model.live="servicio" value="{{ $s->id }}" name="servicio">
                            <span class="sx-opt__body">
                                <b>{{ $s->nombre }}</b>
                                @if ($s->duracion_minutos)<small>~{{ $s->duracion_minutos }} min</small>@endif
                            </span>
                            <x-sitio.icon name="arrow" class="sx-i sx-opt__go" />
                        </label>
                    @endforeach
                    <label class="sx-opt sx-opt--dx">
                        <input type="radio" wire:model.live="servicio" value="dx" name="servicio">
                        <span class="sx-opt__body"><b>No sé qué tiene / Diagnóstico</b><small>Lo revisamos y te decimos</small></span>
                        <x-sitio.icon name="arrow" class="sx-i sx-opt__go" />
                    </label>
                </div>
            @endif

            @error('servicio') <p class="sx-error" role="alert">{{ $message }}</p> @enderror
            <p class="sx-note">La cita es para que ingreses tu vehículo; el tiempo de reparación se confirma tras el diagnóstico.</p>
        </fieldset>

        {{-- 2 · Fecha --}}
        @if ($listo)
            <fieldset class="sx-step sx-step--in" x-init="sxStep($el)">
                <legend>Elige el día</legend>
                <div class="sx-cal">
                    <div class="sx-cal__head">
                        <button type="button" wire:click="mesAnterior" @disabled(! $puedeRetroceder) aria-label="Mes anterior"><x-sitio.icon name="arrow" class="sx-i sx-i--flip" /></button>
                        <span>{{ $mesActual->locale('es')->isoFormat('MMMM YYYY') }}</span>
                        <button type="button" wire:click="mesSiguiente" @disabled(! $puedeAvanzar) aria-label="Mes siguiente"><x-sitio.icon name="arrow" /></button>
                    </div>
                    <div class="sx-cal__week" aria-hidden="true">
                        @foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $d)<span>{{ $d }}</span>@endforeach
                    </div>
                    <div class="sx-cal__days">
                        @for ($i = 1; $i < $mesActual->dayOfWeekIso; $i++)<span></span>@endfor
                        @foreach ($dias as $dia => $libre)
                            <button type="button" wire:click="elegirFecha('{{ $dia }}')" @disabled(! $libre)
                                @class(['is-free' => $libre, 'is-selected' => $fecha === $dia, 'is-today' => $dia === $hoyStr])
                                aria-label="{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $dia)->locale('es')->isoFormat('dddd D [de] MMMM') }}{{ $libre ? '' : ', no disponible' }}"
                                @if ($fecha === $dia) aria-pressed="true" @endif>{{ (int) substr($dia, 8) }}</button>
                        @endforeach
                    </div>
                </div>
            </fieldset>
        @endif

        {{-- 3 · Hora --}}
        @if ($fecha !== '')
            <fieldset class="sx-step sx-step--in" x-init="sxStep($el)">
                <legend>Hora de llegada <small>{{ $diaElegido?->isoFormat('dddd D [de] MMMM') }}</small></legend>
                <div class="sx-times">
                    @foreach ($horas as $h)
                        <button type="button" wire:click="elegirHora('{{ $h }}')" @class(['is-selected' => $hora === $h]) @if ($hora === $h) aria-pressed="true" @endif>{{ $h }}</button>
                    @endforeach
                </div>
                @error('hora') <p class="sx-error" role="alert">{{ $message }}</p> @enderror
            </fieldset>
        @endif

        {{-- 4 · Datos + resumen --}}
        @if ($hora !== '')
            <form wire:submit="agendar" class="sx-step sx-step--in" x-init="sxStep($el)" novalidate>
                <h3 class="sx-legend">Tus datos</h3>

                <dl class="sx-summary">
                    <div><dt>Servicio</dt><dd>{{ $etiquetaServicio }}</dd></div>
                    <div><dt>Día</dt><dd>{{ $diaElegido?->isoFormat('ddd D [de] MMM') }}</dd></div>
                    <div><dt>Llegada</dt><dd>{{ $hora }}</dd></div>
                </dl>

                {{-- Señuelo anti-bots --}}
                <div class="sx-hp" aria-hidden="true"><input type="text" wire:model="sitioWeb" tabindex="-1" autocomplete="off"></div>

                <div class="sx-fields">
                    <div class="sx-field">
                        <label for="sx-nombre">Nombre completo *</label>
                        <input id="sx-nombre" type="text" wire:model="nombre" autocomplete="name" @error('nombre') aria-invalid="true" @enderror>
                        @error('nombre') <p class="sx-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="sx-field">
                        <label for="sx-tel">Teléfono / WhatsApp *</label>
                        <input id="sx-tel" type="tel" inputmode="tel" wire:model.live.debounce.600ms="telefono" autocomplete="tel" @error('telefono') aria-invalid="true" @enderror>
                        @error('telefono') <p class="sx-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    @if ($conocido)
                        <div class="sx-field sx-field--wide sx-known" role="status">
                            <p><b>¡Te reconocemos, {{ $conocido['nombre'] }}!</b> Enviaremos la confirmación a <b>{{ $conocido['correo'] }}</b>, no necesitas escribir tu correo.</p>
                        </div>
                    @else
                        <div class="sx-field sx-field--wide">
                            <label for="sx-correo">Correo electrónico * <small>te enviamos la confirmación</small></label>
                            <input id="sx-correo" type="email" inputmode="email" wire:model="correo" autocomplete="email" @error('correo') aria-invalid="true" @enderror>
                            @error('correo') <p class="sx-error" role="alert">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if ($vehiculos !== [])
                        <div class="sx-field sx-field--wide">
                            <label for="sx-vehiculo">¿Qué vehículo ingresará?</label>
                            <select id="sx-vehiculo" wire:model="vehiculo">
                                <option value="">Selecciona un vehículo…</option>
                                @foreach ($vehiculos as $v)
                                    <option value="{{ $v['id'] }}">{{ $v['etiqueta'] }}</option>
                                @endforeach
                                <option value="otro">Otro vehículo (indícalo en comentarios)</option>
                            </select>
                        </div>
                    @endif
                    <div class="sx-field sx-field--wide">
                        <label for="sx-notas">Comentarios <small>opcional</small></label>
                        <textarea id="sx-notas" wire:model="notas" rows="3"></textarea>
                    </div>
                </div>

                <button type="submit" class="sx-btn sx-btn--block sx-btn--lg" wire:loading.attr="disabled" wire:target="agendar">
                    <span wire:loading.remove wire:target="agendar">Solicitar cita</span>
                    <span wire:loading wire:target="agendar">Enviando…</span>
                    <x-sitio.icon name="arrow" wire:loading.remove wire:target="agendar" />
                </button>
            </form>
        @endif
    @endif
</div>
