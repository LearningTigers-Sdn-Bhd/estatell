<?php

namespace App\Services\BookingEngine;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The driving distance between two points, from the Geoapify Routing API. See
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
        try {
            $response = Http::baseUrl((string) config('services.geoapify.base_url'))
                ->timeout(self::TIMEOUT_SECONDS)
                ->get('/routing', [
                    'waypoints' => "{$fromLatitude},{$fromLongitude}|{$toLatitude},{$toLongitude}",
                    'mode' => 'drive',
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

        if (! $response->successful() || ! is_numeric($metres)) {
            throw new RoadDistanceUnavailable("Geoapify gave no distance (HTTP {$response->status()}).");
        }

        if ($response->json('features.0.properties.ferry') === true) {
            return null;
        }

        return round((float) $metres / 1000, 2);
    }
}
