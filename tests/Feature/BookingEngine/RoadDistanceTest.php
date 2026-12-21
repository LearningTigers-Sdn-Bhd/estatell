<?php

use App\Jobs\SaveRoadDistanceJob;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Services\BookingEngine\RoadDistanceUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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
    Http::fake(['api.geoapify.com/*' => Http::response(geoapifyRoute(['distance' => 5823]))]);

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    expect(savedRoadDistance($this->property))->toBe('5.82');
    Http::assertSent(fn (Request $request): bool => $request['waypoints'] === '5.9317223,116.0981747|5.9101536,116.0914083'
        && $request['mode'] === 'drive'
        && $request['avoid'] === 'ferries');
});

it('saves no distance when no road joins the two', function (int $status, array $body) {
    $this->property->nearbyPlaces()->updateExistingPivot($this->place->id, ['road_distance_km' => 9]);
    Http::fake(['api.geoapify.com/*' => Http::response($body, $status)]);

    SaveRoadDistanceJob::dispatchSync($this->property->id, $this->place->id);

    expect(savedRoadDistance($this->property))->toBeNull();
})->with([
    'no route' => [400, ['message' => 'No path could be found for input']],
    'a ferry on the way' => [200, ['features' => [['properties' => ['distance' => 34334, 'ferry' => true]]]]],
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

        return Http::response(geoapifyRoute(['distance' => 5823]));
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
