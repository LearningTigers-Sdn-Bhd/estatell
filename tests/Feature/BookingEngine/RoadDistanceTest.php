<?php

use App\Jobs\SaveRoadDistanceJob;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Services\BookingEngine\RoadDistanceUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.geoapify.api_key' => 'test-geoapify-key']);

    $this->property = Property::factory()->create(['latitude' => '5.9317223', 'longitude' => '116.0981747']);
    $this->place = NearbyPlace::factory()->create(['latitude' => '5.9101536', 'longitude' => '116.0914083']);
    $this->property->nearbyPlaces()->attach($this->place, ['position' => 1]);
});

/**
 * @param  array<string, mixed>  $properties
 * @return array<string, mixed>
 */
function geoapifyRoute(array $properties): array
{
    return ['features' => [['properties' => $properties]]];
}

function savedRoadDistance(Property $property): ?string
{
    return $property->nearbyPlaces()->sole()->pivot->road_distance_km;
}

it('saves the driving distance from the property to the place', function () {
    Http::fake(['api.geoapify.com/*' => Http::response(geoapifyRoute(['distance' => 5823, 'time' => 540]))]);

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    expect(savedRoadDistance($this->property))->toBe('5.82');
    Http::assertSent(fn (Request $request): bool => $request['waypoints'] === '5.9317223,116.0981747|5.9101536,116.0914083'
        && $request['mode'] === 'drive'
        && $request['avoid'] === 'ferries');
});

it('saves the walking time to a close place only', function (string $placeLatitude, ?int $minutes) {
    $this->place->update(['latitude' => $placeLatitude, 'longitude' => '116.0981747']);
    Http::fake(fn (Request $request) => Http::response(geoapifyRoute($request['mode'] === 'walk' ? ['distance' => 600, 'time' => 550] : ['distance' => 940, 'time' => 80])));

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    expect($this->property->nearbyPlaces()->sole()->pivot)
        ->road_distance_km->toBe('0.94')
        ->walk_minutes->toBe($minutes);
    Http::assertSentCount($minutes === null ? 1 : 2);
})->with([
    'about 1.9 km away' => ['5.9488000', 9],
    'about 2.1 km away' => ['5.9506000', null],
]);

it('saves the walking time when only a path joins the two', function () {
    $this->place->update(['latitude' => '5.9330000', 'longitude' => '116.0981747']);
    Http::fake(fn (Request $request) => $request['mode'] === 'walk' ? Http::response(geoapifyRoute(['distance' => 20, 'time' => 15])) : Http::response([], 400));

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    expect($this->property->nearbyPlaces()->sole()->pivot)
        ->road_distance_km->toBeNull()
        ->walk_minutes->toBe(1);
});

it('keeps the road distance when only the walk gets no answer', function () {
    $this->place->update(['latitude' => '5.9330000', 'longitude' => '116.0981747']);
    Http::fake(fn (Request $request) => $request['mode'] === 'walk' ? Http::response([], 429) : Http::response(geoapifyRoute(['distance' => 940, 'time' => 80])));

    expect(fn () => SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id))->toThrow(RoadDistanceUnavailable::class)
        ->and($this->property->nearbyPlaces()->sole()->pivot)
        ->road_distance_km->toBe('0.94')
        ->walk_minutes->toBeNull();
});

it('saves no distance when no road joins the two', function (int $status, array $body) {
    $this->property->nearbyPlaces()->updateExistingPivot($this->place->id, ['road_distance_km' => 9]);
    Http::fake(['api.geoapify.com/*' => Http::response($body, $status)]);

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    expect(savedRoadDistance($this->property))->toBeNull();
})->with([
    'no route' => [400, ['message' => 'No path could be found for input']],
    'a ferry on the way' => [200, ['features' => [['properties' => ['distance' => 34334, 'time' => 4120, 'ferry' => true]]]]],
]);

it('fails so the queue tries again when Geoapify gives no answer', function (int $status) {
    Http::fake(['api.geoapify.com/*' => Http::response([], $status)]);

    expect(fn () => SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id))->toThrow(RoadDistanceUnavailable::class)
        ->and(savedRoadDistance($this->property))->toBeNull();
})->with(['a refused key' => 401, 'too many requests' => 429, 'a server error' => 500, 'an empty answer' => 200]);

it('keeps the API key out of a connection error', function () {
    Http::fake(['api.geoapify.com/*' => Http::failedConnection('cURL error 28 for https://api.geoapify.com/v1/routing?apiKey=test-geoapify-key')]);

    try {
        SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);
    } catch (RoadDistanceUnavailable $exception) {
    }

    expect((string) ($exception ?? ''))->toContain('Geoapify did not answer.')->not->toContain('test-geoapify-key');
});

it('ignores a distance measured from an old location', function () {
    Http::fake(function () {
        Property::query()->whereKey($this->property->id)->update(['latitude' => '4.2105']);

        return Http::response(geoapifyRoute(['distance' => 5823, 'time' => 540]));
    });

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    expect(savedRoadDistance($this->property))->toBeNull();
});

it('asks Geoapify nothing when there is nothing to look up', function (Closure $arrange) {
    Http::fake();
    $arrange($this->property);

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    Http::assertNothingSent();
})->with([
    'no API key' => fn () => config(['services.geoapify.api_key' => null]),
    'a property with no location' => fn (Property $property) => $property->forceFill(['latitude' => null, 'longitude' => null])->save(),
    'a place the property removed' => fn (Property $property) => $property->nearbyPlaces()->detach(),
]);

describe('nearby-places:fill-road-distances', function () {
    it('queues only places with no road distance, at properties with a location', function () {
        Queue::fake();
        $this->property->nearbyPlaces()->attach(NearbyPlace::factory()->create(), ['position' => 2, 'road_distance_km' => 5.82]);
        Property::factory()->create(['latitude' => null, 'longitude' => null])->nearbyPlaces()->attach($this->place, ['position' => 1]);

        $this->artisan('nearby-places:fill-road-distances')->expectsOutputToContain('1 of 1 missing road distances are in the queue.')->assertSuccessful();

        expect(Queue::pushed(SaveRoadDistanceJob::class)->map(fn (SaveRoadDistanceJob $job): array => [$job->propertyId, $job->nearbyPlaceId])->all())
            ->toBe([[$this->property->id, $this->place->id]]);
    });

    it('spreads the lookups to stay under the limit per second', function () {
        Queue::fake();
        foreach (NearbyPlace::factory()->count(3)->create() as $index => $place) {
            $this->property->nearbyPlaces()->attach($place, ['position' => $index + 2]);
        }

        $this->artisan('nearby-places:fill-road-distances')->assertSuccessful();

        expect(Queue::pushed(SaveRoadDistanceJob::class)->map(fn (SaveRoadDistanceJob $job): int => (int) now()->diffInSeconds($job->delay))->all())
            ->toBe([0, 0, 1, 1]);
    });

    it('does not queue a place that already waits when it runs again', function () {
        Queue::fake();

        $this->artisan('nearby-places:fill-road-distances')->assertSuccessful();
        $this->artisan('nearby-places:fill-road-distances')->assertSuccessful();

        Queue::assertPushedTimes(SaveRoadDistanceJob::class, 1);
    });

    it('asks a place that no road reaches after the places still waiting', function () {
        Http::fake(['api.geoapify.com/*' => Http::response([], 400)]);
        $waiting = NearbyPlace::factory()->create();
        $this->property->nearbyPlaces()->attach($waiting, ['position' => 2]);
        $this->travel(1)->minutes();
        SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);
        Queue::fake();

        $this->artisan('nearby-places:fill-road-distances')->assertSuccessful();

        expect(Queue::pushed(SaveRoadDistanceJob::class)->map(fn (SaveRoadDistanceJob $job): int => $job->nearbyPlaceId)->all())
            ->toBe([$waiting->id, $this->place->id]);
    });

    it('stops when there is no API key', function () {
        Queue::fake();
        config(['services.geoapify.api_key' => null]);

        $this->artisan('nearby-places:fill-road-distances')->expectsOutputToContain('Set GEOAPIFY_API_KEY first.')->assertFailed();

        Queue::assertNothingPushed();
    });
});
