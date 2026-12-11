<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use App\Models\Articulo;
use App\Models\Cita;
use App\Models\Taller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Qué horas se pueden reservar. La cita es el INGRESO del vehículo: ocupa `span` bloques de recepción (cada
 * `agenda_intervalo_min`), no el tiempo que dure la reparación. Un servicio con duración conocida ocupa
 * ceil(duración / intervalo) bloques; sin duración (o diagnóstico) ocupa uno. Cada bloque admite hasta `agenda_capacidad` citas.
 * Cupos por día: un servicio automático con `cupo_diario` admite como máximo ese número de citas; los servicios NO automáticos
 * comparten un solo tope (`agenda_cupo_pendientes`) entre todos. Encima de ambos, `agenda_cupo_total` limita todas las citas del día. Al llenarse, ese día deja de ofrecerse para el servicio.
 */
final class Disponibilidad
{
    /** @var list<int>|null */
    private ?array $porConfirmar = null;

    public function __construct(private readonly Taller $taller) {}

    public function intervalo(): int
    {
        return max(5, (int) $this->taller->agenda_intervalo_min);
    }

    public function capacidad(): int
    {
        return max(1, (int) $this->taller->agenda_capacidad);
    }

    /** Hay horario configurado y modo que admite calendario. */
    public function habilitada(): bool
    {
        return in_array($this->taller->agenda_modo, ['calendario', 'ambos'], true) && SitioHorario::semanal($this->taller) !== [];
    }

    public function bloques(?Articulo $articulo): int
    {
        $duracion = $articulo?->duracion_minutos;

        return $duracion !== null && (int) $duracion > 0 ? max(1, (int) ceil((int) $duracion / $this->intervalo())) : 1;
    }

    public function minimo(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours((int) $this->taller->agenda_anticipacion_horas);
    }

    public function ultimoDia(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(max(1, (int) $this->taller->agenda_dias_max));
    }

    /**
     * @return array<string, bool> 'Y-m-d' => tiene al menos un hueco, para todos los días del mes
     */
    public function diasDelMes(CarbonImmutable $mes, int $bloques, ?Articulo $articulo = null): array
    {
        $inicio = $mes->startOfMonth();
        $fin = $mes->endOfMonth();
        $citas = $this->citas($inicio, $fin);
        $resultado = [];

        for ($dia = $inicio; $dia <= $fin; $dia = $dia->addDay()) {
            $resultado[$dia->toDateString()] = $this->horasEnDia($dia, $bloques, $citas, $articulo) !== [];
        }

        return $resultado;
    }

    /**
     * @return list<string> horas 'H:i' disponibles ese día
     */
    public function horas(CarbonImmutable $dia, int $bloques, ?Articulo $articulo = null): array
    {
        return $this->horasEnDia($dia, $bloques, $this->citas($dia->startOfDay(), $dia->endOfDay()), $articulo);
    }

    public function libre(CarbonImmutable $inicio, int $bloques, ?Articulo $articulo = null): bool
    {
        return in_array($inicio->format('H:i'), $this->horas($inicio, $bloques, $articulo), true);
    }

    /** Se llenó el tope total del taller, el cupo propio del servicio (automático) o el compartido (por confirmar) ese día. */
    public function cupoLleno(CarbonImmutable $dia, ?Articulo $articulo, Collection $citas): bool
    {
        $delDia = $citas->filter(fn (Cita $c): bool => $c->inicia_at->isSameDay($dia));
        $total = (int) $this->taller->agenda_cupo_total;

        if ($total > 0 && $delDia->count() >= $total) {
            return true;
        }

        if ($articulo === null) {
            return false;
        }

        if ($articulo->confirmacion_automatica) {
            $cupo = (int) $articulo->cupo_diario;

            return $cupo > 0 && $delDia->where('articulo_id', $articulo->getKey())->count() >= $cupo;
        }

        $pool = (int) $this->taller->agenda_cupo_pendientes;

        if ($pool <= 0) {
            return false;
        }

        $ids = $this->idsPorConfirmar();

        return $delDia->filter(fn (Cita $c): bool => in_array($c->articulo_id, $ids, true))->count() >= $pool;
    }

    /** @return list<int> servicios del taller sin confirmación automática (los que comparten el cupo común) */
    private function idsPorConfirmar(): array
    {
        return $this->porConfirmar ??= Articulo::query()
            ->where('taller_id', $this->taller->getKey())
            ->where('confirmacion_automatica', false)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  Collection<int, Cita>  $citas
     * @return list<string>
     */
    private function horasEnDia(CarbonImmutable $dia, int $bloques, Collection $citas, ?Articulo $articulo = null): array
    {
        if ($this->cupoLleno($dia, $articulo, $citas)) {
            return [];
        }

        if ($dia->startOfDay()->lt(CarbonImmutable::today()) || $dia->startOfDay()->gt($this->ultimoDia())) {
            return [];
        }

        $intervalo = $this->intervalo();
        $minimo = $this->minimo();
        $horas = [];

        foreach (SitioHorario::semanal($this->taller) as $ventana) {
            if ($ventana['weekday'] !== $dia->dayOfWeek) {
                continue;
            }

            $fin = $dia->setTimeFromTimeString($ventana['end']);

            for ($t = $dia->setTimeFromTimeString($ventana['start']); $t->addMinutes($intervalo * $bloques)->lte($fin); $t = $t->addMinutes($intervalo)) {
                if ($t->lt($minimo)) {
                    continue;
                }

                $cabe = true;

                for ($k = 0; $k < $bloques && $cabe; $k++) {
                    $cabe = $this->ocupacion($citas, $t->addMinutes($k * $intervalo), $intervalo) < $this->capacidad();
                }

                if ($cabe) {
                    $horas[] = $t->format('H:i');
                }
            }
        }

        return array_values(array_unique($horas));
    }

    /** @param Collection<int, Cita> $citas */
    private function ocupacion(Collection $citas, CarbonImmutable $bloque, int $intervalo): int
    {
        $fin = $bloque->addMinutes($intervalo);

        return $citas->filter(fn (Cita $c): bool => $c->inicia_at->lt($fin) && $c->termina_at->gt($bloque))->count();
    }

    /** @return Collection<int, Cita> */
    private function citas(CarbonImmutable $desde, CarbonImmutable $hasta): Collection
    {
        return Cita::query()
            ->where('taller_id', $this->taller->getKey())
            ->whereIn('estatus', Cita::ESTATUS_ACTIVOS)
            ->where('inicia_at', '<', $hasta)
            ->where('termina_at', '>', $desde)
            ->get(['id', 'articulo_id', 'inicia_at', 'termina_at']);
    }
}
