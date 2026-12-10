<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use App\Models\Taller;
use Carbon\CarbonImmutable;

/** Horario semanal de recepción del taller (`agenda_horario`) tal como lo muestra el sitio y lo usa el calendario. */
final class SitioHorario
{
    /**
     * @return list<array{weekday: int, start: string, end: string}> ordenado por día y hora
     */
    public static function semanal(Taller $taller): array
    {
        $rows = [];

        foreach ((array) $taller->agenda_horario as $row) {
            $weekday = $row['weekday'] ?? null;
            $start = self::hora($row['start'] ?? null);
            $end = self::hora($row['end'] ?? null);

            if (is_numeric($weekday) && (int) $weekday >= 0 && (int) $weekday <= 6 && $start !== null && $end !== null && $start < $end) {
                $rows[] = ['weekday' => (int) $weekday, 'start' => $start, 'end' => $end];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a['weekday'], $a['start']] <=> [$b['weekday'], $b['start']]);

        return $rows;
    }

    /**
     * @param  list<array{weekday: int, start: string, end: string}>  $semanal
     * @return array<int, string> día => "9:00 – 14:00, 16:00 – 18:00" o "Cerrado" (lunes primero)
     */
    public static function etiquetas(array $semanal): array
    {
        $labels = [];

        foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday) {
            $ventanas = array_filter($semanal, fn (array $row): bool => $row['weekday'] === $weekday);
            $labels[$weekday] = $ventanas === []
                ? 'Cerrado'
                : implode(', ', array_map(fn (array $row): string => self::corta($row['start']).' – '.self::corta($row['end']), $ventanas));
        }

        return $labels;
    }

    /**
     * @param  list<array{weekday: int, start: string, end: string}>  $semanal
     * @return array{known: bool, open: bool, today: string} known = false si no hay horario (sin insignia)
     */
    public static function estado(array $semanal, CarbonImmutable $ahora): array
    {
        if ($semanal === []) {
            return ['known' => false, 'open' => false, 'today' => ''];
        }

        $hoy = array_values(array_filter($semanal, fn (array $row): bool => $row['weekday'] === $ahora->dayOfWeek));
        $hora = $ahora->format('H:i');
        $abierto = collect($hoy)->contains(fn (array $row): bool => $hora >= $row['start'] && $hora < $row['end']);

        return [
            'known' => true,
            'open' => $abierto,
            'today' => $hoy === [] ? 'Cerrado hoy' : self::etiquetas($hoy)[$ahora->dayOfWeek],
        ];
    }

    private static function hora(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', trim($value), $m) !== 1) {
            return null;
        }

        return str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2];
    }

    private static function corta(string $time): string
    {
        return ltrim(substr($time, 0, 5), '0') ?: '0:00';
    }
}
