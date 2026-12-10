<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Convierte el enlace de Google Maps que pegó el taller en algo que un iframe pueda mostrar. Los enlaces cortos (maps.app.goo.gl) se siguen una vez y se cachean 7 días. El nombre del lugar hace que Google muestre su ficha; las coordenadas fijan el punto exacto.
 */
final class MapEmbed
{
    /**
     * Lo que señala el enlace, o null si no dice nada útil.
     *
     * @return array{name: string|null, coordinates: string|null}|null
     */
    public static function placeFromLink(mixed $link): ?array
    {
        if (! SitioPerfil::isSocialUrl('google_maps', $link)) {
            return null;
        }

        $url = trim((string) $link);
        $place = self::placeFromUrl($url);

        if ($place !== null) {
            return $place;
        }

        $resolved = Cache::remember('sitio:maps-link-v2:'.sha1($url), now()->addDays(7), fn (): string => self::followRedirects($url));

        return $resolved !== '' ? self::placeFromUrl($resolved) : null;
    }

    public static function embedUrl(?string $name, ?string $coordinates): string
    {
        $query = $name ?? $coordinates ?? '';
        $url = 'https://www.google.com/maps?q='.rawurlencode($query);

        if ($name !== null && $coordinates !== null) {
            $url .= '&ll='.rawurlencode($coordinates).'&z=17';
        }

        return $url.'&output=embed';
    }

    private static function followRedirects(string $url): string
    {
        try {
            $response = Http::timeout(5)->withOptions(['allow_redirects' => ['max' => 5]])->get($url);
            $final = (string) ($response->effectiveUri() ?? '');

            return SitioPerfil::isSocialUrl('google_maps', $final) ? $final : '';
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @return array{name: string|null, coordinates: string|null}|null
     */
    private static function placeFromUrl(string $url): ?array
    {
        $decoded = urldecode($url);
        $name = null;
        $coordinates = null;

        if (preg_match('#/maps/place/([^/@?]+)#', $decoded, $match) === 1 && preg_match('/^-?\d+\.\d+,\s*-?\d+\.\d+$/', trim($match[1])) !== 1) {
            $name = trim(str_replace('+', ' ', $match[1]));
        }

        if ($name === null) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

            foreach (['q', 'query', 'destination'] as $key) {
                if (isset($params[$key]) && is_string($params[$key]) && trim($params[$key]) !== '') {
                    $name = trim($params[$key]);
                    break;
                }
            }
        }

        if (preg_match('/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $decoded, $match) === 1
            || preg_match('/@(-?\d+\.\d+),(-?\d+\.\d+)/', $decoded, $match) === 1) {
            $coordinates = $match[1].','.$match[2];
        }

        return $name === null && $coordinates === null ? null : ['name' => $name, 'coordinates' => $coordinates];
    }
}
