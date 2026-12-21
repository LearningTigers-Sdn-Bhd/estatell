<?php

use App\Jobs\SaveRoadDistanceJob;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

const SAND_BAY_LINK = 'https://www.google.com/maps/place/Sand+Bay/@4.2105,101.9758,15z';

/**
 * @return array{owner: User, property: Property, input: array<string, string>, url: string}
 */
function locationSetup(): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create();

    return [
        'owner' => $owner,
        'property' => $property,
        'input' => ['name' => $property->name, 'address_line1' => 'Lot 12', 'city' => 'Kota Kinabalu'],
        'url' => route('settings.profile.update', $property->code),
    ];
}

test('the profile saves the Google Maps link and reads the location from it', function () {
    ['owner' => $owner, 'property' => $property, 'input' => $input, 'url' => $url] = locationSetup();

    $this->actingAs($owner)->put($url, [...$input, 'google_maps_url' => SAND_BAY_LINK])->assertSessionHasNoErrors();

    expect($property->refresh()->google_maps_url)->toBe(SAND_BAY_LINK)
        ->and((float) $property->latitude)->toBe(4.2105)
        ->and((float) $property->longitude)->toBe(101.9758);
    $this->get(route('settings.profile', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('profile.googleMapsUrl', SAND_BAY_LINK)->where('profile.coordinates', '4.2105, 101.9758'));
});

test('a link with no place name is fine for the property itself', function () {
    ['owner' => $owner, 'property' => $property, 'input' => $input, 'url' => $url] = locationSetup();

    $this->actingAs($owner)->put($url, [...$input, 'google_maps_url' => 'https://www.google.com/maps?q=4.2105,101.9758'])->assertSessionHasNoErrors();

    expect((float) $property->refresh()->latitude)->toBe(4.2105);
});

test('a phone link with no location asks for the coordinates, then saves them', function () {
    Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://maps.google.com/?q=Sand+Bay+Resort,+Jalan+Pantai&ftid=0x1:0x2'])]);
    ['owner' => $owner, 'property' => $property, 'input' => $input, 'url' => $url] = locationSetup();

    $this->actingAs($owner)->put($url, [...$input, 'google_maps_url' => 'https://maps.app.goo.gl/abc'])
        ->assertSessionHasErrors(['google_maps_url' => 'This link has no location. Add the coordinates: on Google Maps, press and hold the place, then copy the numbers shown.']);
    expect($property->refresh()->google_maps_url)->toBeNull();

    $this->put($url, [...$input, 'google_maps_url' => 'https://maps.app.goo.gl/abc', 'coordinates' => '4.2105, 101.9758'])->assertSessionHasNoErrors();

    expect($property->refresh()->google_maps_url)->toBe('https://maps.app.goo.gl/abc')
        ->and((float) $property->latitude)->toBe(4.2105);
});

test('the saved coordinates sent back with a new link do not hide the link location', function () {
    ['owner' => $owner, 'property' => $property, 'input' => $input, 'url' => $url] = locationSetup();
    $property->forceFill(['google_maps_url' => SAND_BAY_LINK, 'latitude' => 4.2105, 'longitude' => 101.9758])->save();

    $this->actingAs($owner)->put($url, [...$input, 'google_maps_url' => 'https://www.google.com/maps/place/Pangkor/@4.2297,100.5535,15z', 'coordinates' => '4.2105, 101.9758'])->assertSessionHasNoErrors();

    expect((float) $property->refresh()->latitude)->toBe(4.2297);
});

test('changed coordinates win over the link, to move a wrong pin', function () {
    ['owner' => $owner, 'property' => $property, 'input' => $input, 'url' => $url] = locationSetup();
    $property->forceFill(['google_maps_url' => SAND_BAY_LINK, 'latitude' => 4.2105, 'longitude' => 101.9758])->save();

    $this->actingAs($owner)->put($url, [...$input, 'google_maps_url' => SAND_BAY_LINK, 'coordinates' => '4.2200, 101.9800'])->assertSessionHasNoErrors();

    expect((float) $property->refresh()->latitude)->toBe(4.22)
        ->and((float) $property->longitude)->toBe(101.98);
});

test('an unchanged link is not read again, and removing it clears the location', function () {
    Http::fake();
    ['owner' => $owner, 'property' => $property, 'input' => $input, 'url' => $url] = locationSetup();
    $property->forceFill(['google_maps_url' => 'https://maps.app.goo.gl/abc', 'latitude' => 4.2105, 'longitude' => 101.9758])->save();

    $this->actingAs($owner)->put($url, [...$input, 'google_maps_url' => 'https://maps.app.goo.gl/abc', 'coordinates' => '4.2105, 101.9758'])->assertSessionHasNoErrors();
    Http::assertNothingSent();

    $this->put($url, [...$input, 'google_maps_url' => ''])->assertSessionHasNoErrors();

    expect($property->refresh()->google_maps_url)->toBeNull()
        ->and($property->latitude)->toBeNull()
        ->and($property->longitude)->toBeNull();
});

test('refuses a link that is not a web address or not Google Maps', function (string $link) {
    ['owner' => $owner, 'property' => $property, 'input' => $input, 'url' => $url] = locationSetup();

    $this->actingAs($owner)->put($url, [...$input, 'google_maps_url' => $link])->assertSessionHasErrors('google_maps_url');

    expect($property->refresh()->google_maps_url)->toBeNull();
})->with(['javascript:alert(1)', 'https://evil.example/maps/place/X/@1,2', 'https://www.google.com/search?q=4.2,101.9']);

test('road distances follow the property location', function (array $input, ?string $distance, int $lookups) {
    Queue::fake([SaveRoadDistanceJob::class]);
    ['owner' => $owner, 'property' => $property, 'input' => $profile, 'url' => $url] = locationSetup();
    $property->forceFill(['google_maps_url' => SAND_BAY_LINK, 'latitude' => 4.2105, 'longitude' => 101.9758])->save();
    $place = NearbyPlace::factory()->create();
    $property->nearbyPlaces()->attach($place, ['position' => 1, 'road_distance_km' => 5.82, 'walk_minutes' => 9]);
    $otherProperty = Property::factory()->create();
    $otherProperty->nearbyPlaces()->attach($place, ['position' => 1, 'road_distance_km' => 7.5]);

    $this->actingAs($owner)->put($url, [...$profile, ...$input])->assertSessionHasNoErrors();

    expect($property->nearbyPlaces()->sole()->pivot->road_distance_km)->toBe($distance)
        ->and($property->nearbyPlaces()->sole()->pivot->walk_minutes)->toBe($distance === null ? null : 9)
        ->and($otherProperty->nearbyPlaces()->sole()->pivot->road_distance_km)->toBe('7.50');
    Queue::assertPushedTimes(SaveRoadDistanceJob::class, $lookups);
})->with([
    'moved: cleared and looked up again' => [['google_maps_url' => 'https://www.google.com/maps/place/Pangkor/@4.2297,100.5535,15z'], null, 1],
    'removed: cleared only' => [['google_maps_url' => null], null, 0],
    'another link to the same location: kept' => [['google_maps_url' => 'https://www.google.com/maps/place/Sand+Bay+Resort/@4.2105,101.9758,17z'], '5.82', 0],
    'only the name changed: kept' => [['google_maps_url' => SAND_BAY_LINK, 'name' => 'New Name'], '5.82', 0],
]);

test('a move spreads the road distance lookups to stay under the limit per second', function () {
    Queue::fake([SaveRoadDistanceJob::class]);
    ['owner' => $owner, 'property' => $property, 'input' => $profile, 'url' => $url] = locationSetup();
    foreach (NearbyPlace::factory()->count(5)->create() as $index => $place) {
        $property->nearbyPlaces()->attach($place, ['position' => $index + 1]);
    }

    $this->actingAs($owner)->put($url, [...$profile, 'google_maps_url' => SAND_BAY_LINK])->assertSessionHasNoErrors();

    expect(Queue::pushed(SaveRoadDistanceJob::class)->map(fn (SaveRoadDistanceJob $job): int => (int) now()->diffInSeconds($job->delay))->all())
        ->toBe([0, 0, 1, 1, 2]);
});
