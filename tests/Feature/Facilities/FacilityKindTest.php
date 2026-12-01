<?php

use App\Actions\Facilities\CreateFacility;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\FacilityBoat;
use App\Models\FacilityGuide;
use App\Models\FacilitySlotCrew;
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

test('the migration marks an activity as needing a guide or a boat when one was ever picked for it', function () {
    $property = Property::factory()->create();
    $safari = Facility::factory()->for($property)->byPerson()->activity()->create();
    $walk = Facility::factory()->for($property)->byPerson()->activity()->create();
    $plain = Facility::factory()->for($property)->byPerson()->activity()->create();
    $onsen = Facility::factory()->for($property)->byPerson()->facility()->create();
    $guide = FacilityGuide::factory()->for($property)->create();
    $boat = FacilityBoat::factory()->for($property)->create();
    $crew = fn (Facility $facility, array $picks) => (new FacilitySlotCrew(['facility_id' => $facility->id, 'slot_date' => '2026-10-10', 'starts_at' => '06:00', 'ends_at' => '08:00', ...$picks]))
        ->forceFill(['property_id' => $property->id])->save();
    $crew($safari, ['facility_guide_id' => $guide->id, 'facility_boat_id' => $boat->id]);
    $crew($walk, ['facility_guide_id' => $guide->id]);
    $crew($onsen, ['facility_guide_id' => $guide->id]);

    $migration = require database_path('migrations/2026_12_01_023418_add_crew_needs_to_facilities.php');
    $migration->down();
    $migration->up();

    $needs = fn (Facility $facility) => [$facility->fresh()->needs_guide, $facility->fresh()->needs_boat];
    expect($needs($safari))->toBe([true, true])
        ->and($needs($walk))->toBe([true, false])
        ->and($needs($plain))->toBe([false, false])
        ->and($needs($onsen))->toBe([false, false]);
});
