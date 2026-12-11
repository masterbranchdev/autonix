<?php

declare(strict_types=1);

namespace App\Services\Sitio;

/**
 * Tokens de color del sitio público derivados del color corporativo del taller: el acento se ajusta para
 * mantener contraste legible tanto sobre secciones oscuras como claras, sin importar el color elegido.
 */
final class SitioTema
{
    /**
     * base = color del taller; oscuro = acento legible sobre fondo claro; claro = acento legible sobre fondo oscuro;
     * sobre = color de texto sobre el acento "claro"; rgb = base como "r, g, b".
     *
     * @return array{base: string, oscuro: string, claro: string, sobre: string, rgb: string}
     */
    public static function tokens(string $hex): array
    {
        [$r, $g, $b] = self::rgb($hex);

        // Sobre fondo oscuro: si el color es muy oscuro, se aclara mezclándolo con blanco hasta lograr presencia.
        $claro = $hex;
        for ($i = 1; self::luminancia(...self::rgb($claro)) < 0.28 && $i <= 10; $i++) {
            $claro = self::mezclar($hex, '#ffffff', $i * 0.08);
        }

        // Sobre fondo claro: si el color es muy claro, se oscurece mezclándolo con negro.
        $oscuro = $hex;
        for ($i = 1; self::luminancia(...self::rgb($oscuro)) > 0.17 && $i <= 10; $i++) {
            $oscuro = self::mezclar($hex, '#000000', $i * 0.08);
        }

        return [
            'base' => $hex,
            'oscuro' => $oscuro,
            'claro' => $claro,
            // Texto sobre el acento claro: el que dé más contraste (blanco o casi negro).
            'sobre' => (self::luminancia(...self::rgb($claro)) + 0.05) / 0.053 > 1.05 / (self::luminancia(...self::rgb($claro)) + 0.05) ? '#0b0c0e' : '#ffffff',
            'rgb' => "{$r}, {$g}, {$b}",
        ];
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    private static function luminancia(int $r, int $g, int $b): float
    {
        $canal = static function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $canal($r) + 0.7152 * $canal($g) + 0.0722 * $canal($b);
    }

    private static function mezclar(string $a, string $b, float $peso): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);

        return sprintf('#%02x%02x%02x', ...array_map(
            static fn (int $i): int => (int) round($x[$i] * (1 - $peso) + $y[$i] * $peso),
            [0, 1, 2],
        ));
    }
}
