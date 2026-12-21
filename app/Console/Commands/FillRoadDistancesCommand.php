<?php

namespace App\Console\Commands;

use App\Jobs\SaveRoadDistanceJob;
use App\Models\Property;
use App\Services\BookingEngine\RoadDistance;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Safe to run again: it only takes places with no road distance, and a place already waiting is not queued twice. A
 * place that no road reaches is asked again each time, after the places that have waited longer. See
 * docs/29-booking-engine/06-content-registries.md#road-distance.
 */
#[Signature('nearby-places:fill-road-distances')]
#[Description('Queue a road distance lookup for every nearby place that has none')]
class FillRoadDistancesCommand extends Command
{
    /** A place takes up to two requests (drive and walk), so this stays below Geoapify's free 3,000 a day. */
    public const int LIMIT = 1200;

    public function handle(RoadDistance $roadDistance): int
    {
        if (! $roadDistance->isConfigured()) {
            $this->components->error('Set GEOAPIFY_API_KEY first.');

            return self::FAILURE;
        }

        $missing = Property::query()
            ->join('property_nearby_places', 'property_nearby_places.property_id', '=', 'properties.id')
            ->whereNotNull(['properties.latitude', 'properties.longitude'])
            ->whereNull('property_nearby_places.road_distance_km')
            ->orderBy('property_nearby_places.updated_at')
            ->orderBy('property_nearby_places.id')
            ->toBase();

        $total = $missing->count();
        $rows = $missing->limit(self::LIMIT)->get(['property_nearby_places.property_id', 'property_nearby_places.nearby_place_id']);

        foreach ($rows as $index => $row) {
            SaveRoadDistanceJob::dispatch($row->property_id, $row->nearby_place_id)->delay(SaveRoadDistanceJob::startTime($index));
        }

        $this->components->info("{$rows->count()} of {$total} missing road distances are in the queue.");

        if ($total > $rows->count()) {
            $this->components->warn('Run this again tomorrow for the rest.');
        }

        return self::SUCCESS;
    }
}
