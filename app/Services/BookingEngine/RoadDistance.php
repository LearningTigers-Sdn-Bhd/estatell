<?php

namespace App\Services\BookingEngine;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The driving distance and the walking time between two points, from the Geoapify Routing API. See
 * docs/29-booking-engine/06-content-registries.md#road-distance.
 */
class RoadDistance
{
    private const int TIMEOUT_SECONDS = 10;

    public function isConfigured(): bool
    {
        return filled(config('services.geoapify.api_key'));
    }

    /**
     * Km from one point to the other by road, or null when no road joins them. A route with a ferry counts as no road,
     * because Geoapify adds the sea crossing to the distance.
     *
     * @throws RoadDistanceUnavailable
     */
    public function between(string $fromLatitude, string $fromLongitude, string $toLatitude, string $toLongitude): ?float
    {
        $route = $this->route('drive', "{$fromLatitude},{$fromLongitude}|{$toLatitude},{$toLongitude}");

        return $route === null ? null : round($route['metres'] / 1000, 2);
    }

    /**
     * Whole minutes on foot from one point to the other, at least 1, or null when no path joins them.
     *
     * @throws RoadDistanceUnavailable
     */
    public function walkMinutes(string $fromLatitude, string $fromLongitude, string $toLatitude, string $toLongitude): ?int
    {
        $route = $this->route('walk', "{$fromLatitude},{$fromLongitude}|{$toLatitude},{$toLongitude}");

        return $route === null ? null : max(1, (int) round($route['seconds'] / 60));
    }

    /**
     * @return array{metres: float, seconds: float}|null
     *
     * @throws RoadDistanceUnavailable
     */
    private function route(string $mode, string $waypoints): ?array
    {
        try {
            $response = Http::baseUrl((string) config('services.geoapify.base_url'))
                ->timeout(self::TIMEOUT_SECONDS)
                ->get('/routing', [
                    'waypoints' => $waypoints,
                    'mode' => $mode,
                    'avoid' => 'ferries',
                    'apiKey' => config('services.geoapify.api_key'),
                ]);
        } catch (ConnectionException) {
            // Not passed on as the previous exception: its message holds the URL with the API key.
            throw new RoadDistanceUnavailable('Geoapify did not answer.');
        }

        // Geoapify answers 400 when a point is not near a road or no road joins the two.
        if ($response->status() === 400) {
            return null;
        }

        $metres = $response->json('features.0.properties.distance');
        $seconds = $response->json('features.0.properties.time');

        if (! $response->successful() || ! is_numeric($metres) || ! is_numeric($seconds)) {
            throw new RoadDistanceUnavailable("Geoapify gave no route (HTTP {$response->status()}).");
        }

        if ($response->json('features.0.properties.ferry') === true) {
            return null;
        }

        return ['metres' => (float) $metres, 'seconds' => (float) $seconds];
    }
}
