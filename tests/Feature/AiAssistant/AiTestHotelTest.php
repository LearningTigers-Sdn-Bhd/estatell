<?php

use App\Actions\AiAssistant\BuildAiTestHotel;
use App\Enums\NearbyPlaceStatus;
use App\Enums\UnitStatus;
use App\Models\Amenity;
use App\Models\BookingPreCheckInToken;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\Rate;
use App\Models\Scopes\HideTestHotel;
use App\Models\UnitNight;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AmenitySeeder;
use Inertia\Testing\AssertableInertia as Assert;

function buildTestHotel(string $today = '2026-10-14', bool $teenAgeGroup = false, ?int $maxQuoteRooms = null): Property
{
    return app(BuildAiTestHotel::class)(CarbonImmutable::parse($today), $teenAgeGroup, $maxQuoteRooms)->property;
}

it('builds the test hotel once and moves its dates to today on every build', function () {
    config(['ai.eval_key' => 'sk-eval-1234']);
    $first = buildTestHotel('2026-10-14');
    $hotel = app(BuildAiTestHotel::class)(CarbonImmutable::parse('2026-12-01'));

    expect($hotel->property->id)->toBe($first->id)
        ->and($hotel->property->code)->toBe(BuildAiTestHotel::CODE)
        ->and($hotel->property->name)->toBe('Teluk Biru Resort')
        ->and($hotel->property->settings->ai_openai_key)->toBe('sk-eval-1234')
        ->and(Property::withoutGlobalScope(HideTestHotel::class)->where('is_test_hotel', true)->count())->toBe(1)
        ->and(Rate::query()->whereIn('room_type_id', $hotel->property->roomTypes()->pluck('id'))->min('date'))->toStartWith('2026-12-20')
        ->and($hotel->stay->status)->toBe(UnitStatus::CheckedIn)
        ->and($hotel->stay->arrival_date->toDateString())->toBe('2026-11-29')
        ->and($hotel->stay->departure_date->toDateString())->toBe('2026-12-01')
        ->and(UnitNight::query()->where('reservation_unit_id', $hotel->stay->id)->orderBy('date')->pluck('date')->map->toDateString()->all())->toBe(['2026-11-29', '2026-11-30'])
        ->and(BookingPreCheckInToken::query()->where('reservation_unit_id', $hotel->stay->id)->sole()->token_hash)->toBe(hash('sha256', $hotel->stayToken));
});

it('applies and clears the hotel changes a test case asks for', function () {
    $property = buildTestHotel(teenAgeGroup: true, maxQuoteRooms: 2);

    expect(PropertyAgeGroup::query()->where('property_id', $property->id)->pluck('label')->all())->toContain('Teen')
        ->and($property->settings->ai_max_quote_rooms)->toBe(2);

    $property = buildTestHotel();

    expect(PropertyAgeGroup::query()->where('property_id', $property->id)->pluck('label')->all())->toBe(['Infant', 'Child'])
        ->and($property->settings->ai_max_quote_rooms)->toBe(4);
});

it('links the catalogue amenities and never adds a global one', function () {
    $this->seed(AmenitySeeder::class);
    $amenities = Amenity::query()->count();

    $property = buildTestHotel();

    expect(Amenity::query()->count())->toBe($amenities)
        ->and($property->amenities()->count())->toBe(17);
});

it('hides the test hotel everywhere outside reveal', function () {
    $visible = Property::factory()->create();
    $property = buildTestHotel();
    $admin = User::factory()->admin()->create();

    expect(Property::query()->pluck('id')->all())->toBe([$visible->id])
        ->and(HideTestHotel::reveal(fn () => Property::query()->count()))->toBe(2)
        ->and(HideTestHotel::isRevealed())->toBeFalse();

    $this->actingAs($admin)->get(route('admin.properties.show', $property->code))->assertNotFound();
});

it('leaves the test hotel nearby places out of shared suggestions and the admin list', function () {
    buildTestHotel();
    $admin = User::factory()->admin()->create();

    expect(NearbyPlace::query()->where('status', NearbyPlaceStatus::Approved)->count())->toBe(0)
        ->and(NearbyPlace::query()->count())->toBe(5);

    $this->actingAs($admin)->get('/admin/nearby-places')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('places', 0));
});

it('lists a nearby place of the test hotel once a real hotel uses it or an admin reviewed it', function () {
    buildTestHotel();
    $used = NearbyPlace::query()->where('name', 'Semporna Jetty')->sole();
    Property::factory()->create()->nearbyPlaces()->attach($used->id, ['position' => 1]);
    $rejected = NearbyPlace::query()->where('name', 'Tawau Airport')->sole();
    $rejected->update(['status' => NearbyPlaceStatus::Rejected]);

    $this->actingAs(User::factory()->admin()->create())->get('/admin/nearby-places')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('places', 2)
            ->where('places.0.id', $used->id)
            ->where('places.0.propertiesCount', 1)
            ->where('places.1.id', $rejected->id));
});
