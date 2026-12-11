<?php

declare(strict_types=1);

namespace App\Livewire\Sitio;

use App\Models\Articulo;
use App\Models\Taller;
use App\Services\Sitio\AgendarCita as CrearCita;
use App\Services\Sitio\Disponibilidad;
use App\Services\Sitio\HorarioNoDisponible;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Calendario público: servicio → fecha → hora → datos. Solo recibe horas libres; nunca consulta ni muestra clientes. */
class AgendarCita extends Component
{
    #[Locked]
    public int $tallerId;

    /** Id del servicio del catálogo; vacío = aún no elige. */
    public string $servicio = '';

    public string $mes = '';

    public string $fecha = '';

    public string $hora = '';

    public string $nombre = '';

    public string $telefono = '';

    public string $correo = '';

    public string $notas = '';

    /** '' = sin elegir, 'otro' = vehículo no registrado, o id de un vehículo del cliente. */
    public string $vehiculo = '';

    /** Vehículos encontrados por teléfono (solo etiquetas parciales). Se revalida el id al guardar. @var list<array{id: int, etiqueta: string}> */
    public array $vehiculos = [];

    /** Cliente ya registrado con ese teléfono y con correo guardado: solo etiquetas parciales, nunca el correo real. @var array{nombre: string, correo: string}|null */
    public ?array $conocido = null;

    /** Señuelo anti-bots: un humano no lo ve ni lo llena. */
    public string $sitioWeb = '';

    public bool $agendada = false;

    public string $resumen = '';

    public bool $confirmada = false;

    public function mount(int $tallerId): void
    {
        $this->tallerId = $tallerId;
        $this->mes = CarbonImmutable::today()->startOfMonth()->format('Y-m');
    }

    public function updatedServicio(): void
    {
        $this->reset('fecha', 'hora');
    }

    public function updatedFecha(): void
    {
        $this->reset('hora');
    }

    public function mesAnterior(): void
    {
        $nuevo = CarbonImmutable::createFromFormat('Y-m-d', $this->mes.'-01')->subMonth();

        if ($nuevo->gte(CarbonImmutable::today()->startOfMonth())) {
            $this->mes = $nuevo->format('Y-m');
        }
    }

    public function mesSiguiente(): void
    {
        $nuevo = CarbonImmutable::createFromFormat('Y-m-d', $this->mes.'-01')->addMonth();

        if ($nuevo->lte($this->agenda()->ultimoDia())) {
            $this->mes = $nuevo->format('Y-m');
        }
    }

    public function elegirFecha(string $fecha): void
    {
        $dia = $this->parseDia($fecha);

        if ($dia !== null && $this->agenda()->horas($dia, $this->bloques(), $this->articulo()) !== []) {
            $this->fecha = $dia->toDateString();
            $this->hora = '';
        }
    }

    public function elegirHora(string $hora): void
    {
        $dia = $this->parseDia($this->fecha);

        if ($dia !== null && in_array($hora, $this->agenda()->horas($dia, $this->bloques(), $this->articulo()), true)) {
            $this->hora = $hora;
        }
    }

    public function agendar(): void
    {
        if ($this->sitioWeb !== '') {
            $this->agendada = true; // un bot cree que funcionó; no se guarda nada

            return;
        }

        // Se revalida en el servidor: el correo del CRM solo exime si el teléfono sigue coincidiendo con un cliente único.
        $correoGuardado = app(CrearCita::class)->correoRegistrado($this->taller(), $this->telefono);

        $datos = $this->validate([
            'servicio' => ['required', 'string'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
            'nombre' => ['required', 'string', 'min:2', 'max:100'],
            'telefono' => ['required', 'string', 'regex:/^[0-9+()\-\s]{10,20}$/'],
            'correo' => [$correoGuardado !== null ? 'nullable' : 'required', 'email:rfc', 'max:120'],
            'notas' => ['nullable', 'string', 'max:500'],
            'vehiculo' => ['nullable', 'string', 'max:10'],
        ], [], [
            'servicio' => 'servicio', 'fecha' => 'fecha', 'hora' => 'hora', 'nombre' => 'nombre', 'telefono' => 'teléfono', 'correo' => 'correo electrónico',
            'notas' => 'comentarios',
        ]);

        $llave = 'sitio-cita:'.request()->ip().':'.$this->tallerId;

        if (RateLimiter::tooManyAttempts($llave, 5)) {
            $this->addError('nombre', 'Demasiadas solicitudes. Intenta de nuevo más tarde.');

            return;
        }

        RateLimiter::hit($llave, 3600);

        if ($this->articulo() === null) {
            $this->addError('servicio', 'Elige un servicio válido.');

            return;
        }

        $taller = $this->taller();
        $inicio = CarbonImmutable::createFromFormat('Y-m-d H:i', $datos['fecha'].' '.$datos['hora']);

        try {
            $cita = app(CrearCita::class)->crear($taller, $this->articulo(), $inicio, [
                'nombre' => trim($datos['nombre']),
                'telefono' => trim($datos['telefono']),
                'correo' => $correoGuardado ?? trim($datos['correo']),
                'vehiculo_id' => ctype_digit($this->vehiculo) ? (int) $this->vehiculo : null,
                'notas' => filled($datos['notas']) ? trim($datos['notas']) : null,
            ]);
        } catch (HorarioNoDisponible) {
            $this->reset('hora');
            $this->addError('hora', 'Ese horario acaba de ocuparse. Elige otro.');

            return;
        }

        $this->resumen = $cita->inicia_at->locale('es')->isoFormat('dddd D [de] MMMM, h:mm A');
        $this->confirmada = $cita->estatus === 'Confirmada';
        $this->agendada = true;
    }

    public function render(): View
    {
        $agenda = $this->agenda();
        $bloques = $this->bloques();
        $mes = CarbonImmutable::createFromFormat('Y-m-d', $this->mes.'-01');
        $dia = $this->parseDia($this->fecha);

        return view('livewire.sitio.agendar-cita', [
            'servicios' => $this->servicios(),
            'listo' => $this->servicio !== '',
            'mesActual' => $mes,
            'dias' => $this->servicio !== '' ? $agenda->diasDelMes($mes, $bloques, $this->articulo()) : [],
            'horas' => $dia !== null && $this->servicio !== '' ? $agenda->horas($dia, $bloques, $this->articulo()) : [],
            'puedeRetroceder' => $mes->gt(CarbonImmutable::today()->startOfMonth()),
            'puedeAvanzar' => $mes->addMonth()->lte($agenda->ultimoDia()),
        ]);
    }

    private function taller(): Taller
    {
        return Taller::query()->findOrFail($this->tallerId);
    }

    private function agenda(): Disponibilidad
    {
        return new Disponibilidad($this->taller());
    }

    public function updatedTelefono(): void
    {
        $this->reset('vehiculo');
        $this->vehiculos = $this->buscarVehiculos();
        $this->conocido = $this->vehiculos !== [] || $this->telefonoCompleto()
            ? app(CrearCita::class)->perfilParcial($this->taller(), $this->telefono)
            : null;
        $this->resetErrorBag('correo');
    }

    private function telefonoCompleto(): bool
    {
        return strlen((string) preg_replace('/\D+/', '', $this->telefono)) >= 10;
    }

    /** @return list<array{id: int, etiqueta: string}> */
    private function buscarVehiculos(): array
    {
        $digitos = preg_replace('/\D+/', '', $this->telefono);

        if (strlen($digitos) < 10) {
            return [];
        }

        $llave = 'sitio-vehiculos:'.request()->ip().':'.$this->tallerId;

        if (RateLimiter::tooManyAttempts($llave, 15)) {
            return [];
        }

        RateLimiter::hit($llave, 3600);

        return app(CrearCita::class)->vehiculosPorTelefono($this->taller(), $this->telefono);
    }

    private function articulo(): ?Articulo
    {
        if ($this->servicio === '' || ! ctype_digit($this->servicio)) {
            return null;
        }

        return Articulo::query()
            ->where('taller_id', $this->tallerId)
            ->where('tipo', 'Servicio')
            ->where('visible_en_sitio', true)
            ->where('agendable', true)
            ->find((int) $this->servicio);
    }

    private function bloques(): int
    {
        return $this->agenda()->bloques($this->articulo());
    }

    /** @return Collection<int, Articulo> */
    private function servicios(): Collection
    {
        return Articulo::query()
            ->where('taller_id', $this->tallerId)
            ->where('tipo', 'Servicio')
            ->where('visible_en_sitio', true)
            ->where('agendable', true)
            ->orderBy('orden_sitio')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'duracion_minutos']);
    }

    private function parseDia(string $fecha): ?CarbonImmutable
    {
        try {
            $dia = CarbonImmutable::createFromFormat('!Y-m-d', $fecha);
        } catch (\Throwable) {
            return null;
        }

        return $dia !== false && $dia->toDateString() === $fecha ? $dia : null;
    }
}
