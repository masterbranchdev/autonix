<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use App\Models\Taller;
use Illuminate\Support\Facades\Storage;

/** Utilidades del perfil público del taller: validación de redes sociales, URLs de archivos y limpieza de huérfanos. */
final class SitioPerfil
{
    public const DISK = 's3';

    public const MAX_GALERIA = 20;

    public const DEFAULT_COLOR = '#1f2937';

    /** Red social => hosts a los que puede apuntar su enlace. */
    public const SOCIAL_HOSTS = [
        'instagram' => ['instagram.com'],
        'tiktok' => ['tiktok.com'],
        'facebook' => ['facebook.com', 'fb.com', 'fb.me'],
        'google_maps' => ['google.com', 'goo.gl', 'maps.app.goo.gl', 'g.page', 'g.co'],
    ];

    /** Enlace https hacia el host de la red (o un subdominio), sin usuario ni contraseña. */
    public static function isSocialUrl(string $network, mixed $url): bool
    {
        if (! is_string($url) || ! isset(self::SOCIAL_HOSTS[$network])) {
            return false;
        }

        $parts = parse_url(trim($url));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        foreach (self::SOCIAL_HOSTS[$network] as $allowed) {
            if ($host === $allowed || str_ends_with($host, ".{$allowed}")) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> red => url, solo las válidas */
    public static function redes(Taller $taller): array
    {
        return array_filter([
            'instagram' => self::isSocialUrl('instagram', $taller->sitio_instagram) ? trim((string) $taller->sitio_instagram) : null,
            'tiktok' => self::isSocialUrl('tiktok', $taller->sitio_tiktok) ? trim((string) $taller->sitio_tiktok) : null,
            'facebook' => self::isSocialUrl('facebook', $taller->sitio_facebook) ? trim((string) $taller->sitio_facebook) : null,
        ]);
    }

    public static function color(Taller $taller): string
    {
        return is_string($taller->sitio_color) && preg_match('/^#[0-9a-fA-F]{6}$/', $taller->sitio_color) === 1
            ? $taller->sitio_color
            : self::DEFAULT_COLOR;
    }

    public static function url(?string $path): ?string
    {
        return filled($path) ? Storage::disk(self::DISK)->url($path) : null;
    }

    /**
     * Rutas de archivo que cambiaron: borra del bucket las que el taller ya no usa.
     *
     * @param  list<string|null>  $antes
     * @param  list<string|null>  $despues
     */
    public static function eliminarHuerfanos(array $antes, array $despues): void
    {
        $huerfanos = array_values(array_filter(
            $antes,
            fn (?string $path): bool => filled($path) && ! in_array($path, $despues, true),
        ));

        if ($huerfanos !== []) {
            Storage::disk(self::DISK)->delete($huerfanos);
        }
    }
}
