<?php

namespace App\Services\BookingEngine;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Reads a place name and coordinates from a Google Maps link. It makes no Google API call. A short `maps.app.goo.gl`
 * link is followed through one redirect on the server, for that host only. A link shared from the phone app can open
 * to an address with no coordinates, so the caller may pass coordinates the user typed; they win over the link. See
 * docs/29-booking-engine/06-content-registries.md#reading-a-google-maps-link.
 */
class GoogleMapsLink
{
    /** Google on `.com` or a country domain (`google.com.my`, `google.co.th`, `google.de`), with `www.`, `maps.` or nothing. */
    private const string LONG_HOST = '/^(?:www\.|maps\.)?google\.(?:com|com\.[a-z]{2}|co\.[a-z]{2}|[a-z]{2})$/';

    private const string SHORT_HOST = 'maps.app.goo.gl';

    private const string SEARCH_SHARE_HOST = 'share.google';

    private const string NUMBER = '-?\d+(?:\.\d+)?';

    /** Query parameters that hold a place: `q` and `query` hold a name or coordinates, `ll` only coordinates. */
    private const array PLACE_PARAMETERS = ['q', 'query', 'll'];

    /** A plus code at the start of an address, such as "XHPR+4MV ". The query string turns its `+` into a space. */
    private const string PLUS_CODE = '/^[23456789CFGHJMPQRVWX]{4,8}[+ ][23456789CFGHJMPQRVWX]{2,3}\s+/i';

    /**
     * @param  string|null  $coordinates  "lat, lng" the user typed. They win over the link, unless `$coordinatesWin` is
     *                                    false: then they are used only when the link has none.
     * @param  string|null  $fallbackName  The name to use when the link has none, such as the property's own name.
     *
     * @throws InvalidMapsLink
     */
    public function parse(string $link, ?string $coordinates = null, ?string $fallbackName = null, bool $coordinatesWin = true): MapsPlace
    {
        $link = $this->withHttps(trim($link));
        $host = $this->host($link);

        if ($host === self::SEARCH_SHARE_HOST) {
            throw new InvalidMapsLink(__('That is a Google Search link. Open the place in the Google Maps app, tap Share and copy that link.'));
        }

        if ($host === self::SHORT_HOST) {
            $link = $this->followShortLink($link);
        }

        if (! $this->isMapsLink($link)) {
            throw new InvalidMapsLink(__('Enter a full Google Maps link.'));
        }

        $typed = filled($coordinates) ? $this->typedCoordinates((string) $coordinates) : null;
        $point = $coordinatesWin ? ($typed ?? $this->coordinates($link)) : ($this->coordinates($link) ?? $typed);

        if ($point === null) {
            throw new InvalidMapsLink(__('This link has no location. Add the coordinates: on Google Maps, press and hold the place, then copy the numbers shown.'));
        }

        $name = $this->name($link) ?? (filled($fallbackName) ? trim((string) $fallbackName) : null);

        if ($name === null) {
            throw new InvalidMapsLink(__('This link has no place name. Open the place on Google Maps and copy its link.'));
        }

        return new MapsPlace($name, $point[0], $point[1], $link);
    }

    /**
     * An `http` Google link is read as `https`. Other hosts keep their scheme, so they are refused.
     */
    private function withHttps(string $link): string
    {
        $parts = parse_url($link);

        if (is_array($parts) && strtolower($parts['scheme'] ?? '') === 'http' && preg_match(self::LONG_HOST, strtolower($parts['host'] ?? '')) === 1) {
            return 'https'.substr($link, 4);
        }

        return $link;
    }

    private function host(string $link): ?string
    {
        $parts = parse_url($link);

        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port'])) {
            return null;
        }

        return strtolower($parts['host'] ?? '') ?: null;
    }

    /**
     * A Google host, and a Maps address on it: `maps.google.…` or a path under `/maps`.
     */
    private function isMapsLink(string $link): bool
    {
        $host = $this->host($link);

        if ($host === null || preg_match(self::LONG_HOST, $host) !== 1) {
            return false;
        }

        return str_starts_with($host, 'maps.') || preg_match('#^/maps(?:/|$)#i', (string) parse_url($link, PHP_URL_PATH)) === 1;
    }

    private function followShortLink(string $link): string
    {
        try {
            $location = Http::withoutRedirecting()->timeout(5)->get($link)->header('Location');
        } catch (ConnectionException) {
            throw new InvalidMapsLink(__('That link could not be opened. Try the full link from Google Maps.'));
        }

        if ($location === '' || ! $this->isMapsLink($location)) {
            throw new InvalidMapsLink(__('That link could not be read. Try the full link from Google Maps.'));
        }

        return $location;
    }

    /**
     * The name from `/maps/place/{name}` or `/maps/search/{name}`, else from a `q` or `query` address such as
     * "XHPR+4MV Fountain Park, Raj Bhavan Rd, Bengaluru": the plus code is dropped and the text before the first comma kept.
     */
    private function name(string $link): ?string
    {
        $segment = $this->pathPlace($link);

        if ($segment !== null && $this->pair($segment) === null && ($name = $this->clean($segment)) !== null) {
            return $name;
        }

        foreach (['q', 'query'] as $key) {
            $value = $this->query($link)[$key] ?? null;

            if (! is_string($value) || $this->pair($value) !== null) {
                continue;
            }

            $name = $this->clean(explode(',', (string) preg_replace(self::PLUS_CODE, '', trim($value)))[0]);

            if ($name !== null) {
                return $name;
            }
        }

        return null;
    }

    /**
     * The pin (`!3d..!4d..`) wins, then a place parameter, then a `/place/` or `/search/` path of coordinates, then the
     * map view (`@lat,lng`).
     *
     * @return array{0: string, 1: string}|null
     */
    private function coordinates(string $link): ?array
    {
        $number = self::NUMBER;

        if (preg_match_all("/!3d({$number})!4d({$number})/i", $link, $matches, PREG_SET_ORDER)) {
            $last = end($matches);

            return $this->inRange($last[1], $last[2]);
        }

        foreach (self::PLACE_PARAMETERS as $key) {
            $value = $this->query($link)[$key] ?? null;

            if (is_string($value) && ($pair = $this->pair($value)) !== null) {
                return $pair;
            }
        }

        $segment = $this->pathPlace($link);

        if ($segment !== null && ($pair = $this->pair($segment)) !== null) {
            return $pair;
        }

        if (preg_match_all("/@({$number}),({$number})(?:,|\/|\?|#|$)/i", $link, $matches, PREG_SET_ORDER)) {
            $last = end($matches);

            return $this->inRange($last[1], $last[2]);
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string}
     *
     * @throws InvalidMapsLink
     */
    private function typedCoordinates(string $text): array
    {
        return $this->pair($text) ?? throw new InvalidMapsLink(__('Enter the coordinates as latitude, longitude, for example 5.9788, 116.0753.'));
    }

    /**
     * The decoded `{text}` of `/maps/place/{text}` or `/maps/search/{text}`.
     */
    private function pathPlace(string $link): ?string
    {
        if (! preg_match('#/maps/(?:place|search)/([^/?\#]+)#i', (string) parse_url($link, PHP_URL_PATH), $match)) {
            return null;
        }

        return str_replace('+', ' ', rawurldecode($match[1]));
    }

    private function clean(string $text): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', str_replace('+', ' ', $text)));

        return $name === '' ? null : $name;
    }

    /**
     * "5.9788,116.0753" or "5.9788, 116.0753" read as a latitude and longitude in range, else null.
     *
     * @return array{0: string, 1: string}|null
     */
    private function pair(string $text): ?array
    {
        $number = self::NUMBER;

        if (! preg_match("/^\s*({$number})\s*,\s*({$number})\s*$/", $text, $match)) {
            return null;
        }

        return $this->inRange($match[1], $match[2]);
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function inRange(string $latitude, string $longitude): ?array
    {
        if (abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
            return null;
        }

        return [$latitude, $longitude];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function query(string $link): array
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        return $query;
    }
}
