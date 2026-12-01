<?php

use App\Actions\Facilities\CreateFacility;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\Property;
use App\Models\User;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function facilityKindAttributes(array $overrides = []): array
{
    return array_merge([
        'name' => 'Island hopping',
        'booked_by' => 'person',
        'capacity' => 20,
        'default_amount' => '80.00',
        'rate_basis' => 'each',
        'active' => true,
    ], $overrides);
}

test('the migration gives facilities booked by person the Activity kind and by item the Facility kind', function () {
    $property = Property::factory()->create();
    $tour = Facility::factory()->for($property)->byPerson()->facility()->create();
    $hall = Facility::factory()->for($property)->activity()->create();

    $migration = require database_path('migrations/2026_12_01_015313_add_kind_to_facilities.php');
    $migration->down();
    $migration->up();

    expect($tour->fresh()->kind)->toBe(FacilityKind::Activity)
        ->and($hall->fresh()->kind)->toBe(FacilityKind::Facility);
});

test('the activities and facilities scopes return only their own kind', function () {
    $property = Property::factory()->create();
    $tour = Facility::factory()->for($property)->byPerson()->create();
    $onsen = Facility::factory()->for($property)->byPerson()->facility()->create();
    $hall = Facility::factory()->for($property)->create();

    expect(Facility::query()->activities()->pluck('id')->all())->toBe([$tour->id])
        ->and(Facility::query()->facilities()->orderBy('id')->pluck('id')->all())->toBe([$onsen->id, $hall->id]);
});

test('a new facility without a kind takes it from how it is booked', function () {
    $owner = User::factory()->owner()->create();
    $create = app(CreateFacility::class);

    $tour = $create($owner->property, $owner, facilityKindAttributes());
    $hall = $create($owner->property, $owner, facilityKindAttributes(['name' => 'Hall', 'booked_by' => 'item', 'capacity' => 1, 'rate_basis' => 'day']));

    expect($tour->fresh()->kind)->toBe(FacilityKind::Activity)
        ->and($hall->fresh()->kind)->toBe(FacilityKind::Facility);
});

test('a new facility keeps the kind it is given', function () {
    $owner = User::factory()->owner()->create();

    $onsen = app(CreateFacility::class)($owner->property, $owner, facilityKindAttributes(['name' => 'Public onsen', 'kind' => 'facility']));

    expect($onsen->fresh()->kind)->toBe(FacilityKind::Facility);
});
