<?php

use App\Enums\DefaultRoleEnum;
use App\Features\MykadReader;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

function runTurnOnMykadReaderMigration(): void
{
    (include database_path('migrations/2026_12_20_233841_turn_on_mykad_reader_for_existing_properties.php'))->up();
    Feature::flushCache();
}

test('the MyKad Reader is off for a new property', function () {
    expect(Feature::for(Property::factory()->create())->active(MykadReader::class))->toBeFalse();
});

test('the migration turns the MyKad Reader on for every existing property', function () {
    $properties = Property::factory()->count(2)->create();
    Feature::for($properties[1])->deactivate(MykadReader::class);

    runTurnOnMykadReaderMigration();
    runTurnOnMykadReaderMigration();

    expect(Feature::for($properties[0])->active(MykadReader::class))->toBeTrue()
        ->and(Feature::for($properties[1])->active(MykadReader::class))->toBeTrue()
        ->and(DB::table('features')->where('name', 'mykad-reader')->count())->toBe(2);
});

test('pages share mykadReaderOn from the property feature', function () {
    $staff = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create();
    $url = route('guests.index', $staff->property->code);

    $this->actingAs($staff)->get($url)
        ->assertInertia(fn (Assert $page) => $page->where('mykadReaderOn', false));

    Feature::for($staff->property)->activate(MykadReader::class);

    $this->actingAs($staff)->get($url)
        ->assertInertia(fn (Assert $page) => $page->where('mykadReaderOn', true));
});
