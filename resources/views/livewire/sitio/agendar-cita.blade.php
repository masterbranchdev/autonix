<div class="space-y-5" id="agendar">
    @if ($agendada)
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
            <p class="text-3xl">✅</p>
            <h3 class="mt-2 text-lg font-bold text-emerald-900">{{ $confirmada ? '¡Cita confirmada!' : '¡Solicitud enviada!' }}</h3>
            <p class="mt-1 text-sm text-emerald-800">
                @if ($confirmada)
                    Tu cita quedó confirmada para <strong>{{ $resumen }}</strong>. Te esperamos.
                @else
                    Pediste tu cita para <strong>{{ $resumen }}</strong>. El taller la confirmará contigo; te enviamos un correo con los detalles.
                @endif
            </p>
        </div>
    @else
        {{-- 1. Servicio --}}
        <div>
            <label class="mb-1 block text-sm font-semibold text-gray-700">1. ¿Qué necesitas?</label>
            <select wire:model.live="servicio" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm shadow-sm">
                <option value="">Selecciona un servicio…</option>
                @foreach ($servicios as $s)
                    <option value="{{ $s->id }}">{{ $s->nombre }}@if ($s->duracion_minutos) · ~{{ $s->duracion_minutos }} min @endif</option>
                @endforeach
                <option value="dx">No sé qué tiene / Diagnóstico</option>
            </select>
            @error('servicio') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            <p class="mt-1 text-xs text-gray-500">La cita es para que ingreses tu vehículo; el tiempo de reparación se confirma tras el diagnóstico.</p>
        </div>

        @if ($listo)
            {{-- 2. Fecha --}}
            <div>
                <label class="mb-2 block text-sm font-semibold text-gray-700">2. Elige el día</label>
                <div class="rounded-xl border border-gray-200 p-3">
                    <div class="mb-2 flex items-center justify-between">
                        <button type="button" wire:click="mesAnterior" @disabled(! $puedeRetroceder) class="rounded-lg px-3 py-1 text-lg hover:bg-gray-100 disabled:opacity-30">‹</button>
                        <span class="text-sm font-bold capitalize">{{ $mesActual->locale('es')->isoFormat('MMMM YYYY') }}</span>
                        <button type="button" wire:click="mesSiguiente" @disabled(! $puedeAvanzar) class="rounded-lg px-3 py-1 text-lg hover:bg-gray-100 disabled:opacity-30">›</button>
                    </div>
                    <div class="grid grid-cols-7 gap-1 text-center text-xs text-gray-500">
                        @foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $d) <div class="py-1 font-semibold">{{ $d }}</div> @endforeach
                    </div>
                    <div class="grid grid-cols-7 gap-1 text-center">
                        @for ($i = 1; $i < $mesActual->dayOfWeekIso; $i++) <div></div> @endfor
                        @foreach ($dias as $dia => $libre)
                            <button type="button" wire:click="elegirFecha('{{ $dia }}')" @disabled(! $libre)
                                class="rounded-lg py-2 text-sm {{ $fecha === $dia ? 'font-bold text-white' : ($libre ? 'font-semibold hover:bg-gray-100' : 'text-gray-300') }}"
                                @if ($fecha === $dia) style="background: var(--c)" @endif>{{ (int) substr($dia, 8) }}</button>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        {{-- 3. Hora --}}
        @if ($fecha !== '')
            <div>
                <label class="mb-2 block text-sm font-semibold text-gray-700">3. Hora de llegada</label>
                <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                    @foreach ($horas as $h)
                        <button type="button" wire:click="elegirHora('{{ $h }}')"
                            class="rounded-lg border py-2 text-sm font-semibold {{ $hora === $h ? 'text-white' : 'border-gray-200 hover:bg-gray-100' }}"
                            @if ($hora === $h) style="background: var(--c); border-color: var(--c)" @endif>{{ $h }}</button>
                    @endforeach
                </div>
                @error('hora') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        @endif

        {{-- 4. Datos --}}
        @if ($hora !== '')
            <form wire:submit="agendar" class="space-y-3">
                <label class="block text-sm font-semibold text-gray-700">4. Tus datos</label>
                {{-- Señuelo anti-bots --}}
                <div class="hidden" aria-hidden="true"><input type="text" wire:model="sitioWeb" tabindex="-1" autocomplete="off"></div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <input type="text" wire:model="nombre" placeholder="Nombre completo *" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm" autocomplete="name">
                        @error('nombre') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <input type="tel" wire:model="telefono" placeholder="Teléfono / WhatsApp *" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm" autocomplete="tel">
                        @error('telefono') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <input type="email" wire:model="correo" placeholder="Correo electrónico * (te enviamos la confirmación)" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm" autocomplete="email">
                        @error('correo') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <input type="text" wire:model="marca" placeholder="Marca del vehículo" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                    <input type="text" wire:model="modelo" placeholder="Modelo" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                    <div>
                        <input type="text" wire:model="anio" inputmode="numeric" placeholder="Año" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
                        @error('anio') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <input type="text" wire:model="placas" placeholder="Placas" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm uppercase">
                </div>
                <textarea wire:model="notas" rows="2" placeholder="Comentarios (opcional)" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm"></textarea>

                <button type="submit" wire:loading.attr="disabled" class="w-full rounded-xl px-5 py-3 font-bold text-white shadow" style="background: var(--c)">
                    <span wire:loading.remove wire:target="agendar">Solicitar cita</span>
                    <span wire:loading wire:target="agendar">Enviando…</span>
                </button>
            </form>
        @endif
    @endif
</div>
