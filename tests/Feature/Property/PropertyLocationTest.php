<?php

use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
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
