<?php

use App\Data\Reservations\ReservationListFiltersData;
use App\Data\Reservations\ReservationListScope;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewRule;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Services\Reservations\ReservationDirectory;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->ridge = Property::factory()->create();
    $this->river = Property::factory()->create();
    $this->other = Property::factory()->create();
    $this->directory = app(ReservationDirectory::class);
});

function scopeBooking(Property $property, string $reference, string $arrival, string $departure, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'reference' => $reference, 'status' => $status]);
    ReservationUnit::factory()->for($reservation)->withNights()->create([
        'room_type_id' => RoomType::factory()->for($property)->create()->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'status' => $status === ReservationStatus::Cancelled ? UnitStatus::Cancelled : UnitStatus::Confirmed,
    ]);

    return $reservation;
}

/**
 * @return list<string>
 */
function scopeReferences(ReservationListScope $scope, ReservationListFiltersData $filters): array
{
    return test()->directory->all($scope, $filters)->pluck('reference')->sort()->values()->all();
}

test('a scope of several properties lists their reservations and no others', function () {
    scopeBooking($this->ridge, 'RIDGE-1', '2026-10-12', '2026-10-14');
    scopeBooking($this->river, 'RIVER-1', '2026-10-13', '2026-10-15');
    scopeBooking($this->other, 'OTHER-1', '2026-10-12', '2026-10-14');
    $filters = new ReservationListFiltersData(stayMode: 'custom', stayFrom: '2026-10-12');
    $scope = ReservationListScope::properties([$this->ridge, $this->river]);

    expect(scopeReferences($scope, $filters))->toBe(['RIDGE-1', 'RIVER-1'])
        ->and($this->directory->count($scope, $filters))->toBe(2)
        ->and(scopeReferences(ReservationListScope::of($this->ridge), $filters))->toBe(['RIDGE-1']);
});

test('each property moves the dates by its own day shift', function () {
    scopeBooking($this->ridge, 'RIDGE-TODAY', '2026-10-12', '2026-10-14');
    scopeBooking($this->river, 'RIVER-TODAY', '2026-10-11', '2026-10-13');
    scopeBooking($this->river, 'RIVER-TOMORROW', '2026-10-12', '2026-10-14');
    $filters = new ReservationListFiltersData(rule: ReservationViewRule::Arrivals, stayMode: 'custom', stayFrom: '2026-10-12', stayTo: '2026-10-12');
    $scope = ReservationListScope::properties([$this->ridge, $this->river], [$this->river->id => -1]);

    expect(scopeReferences($scope, $filters))->toBe(['RIDGE-TODAY', 'RIVER-TODAY'])
        ->and(scopeReferences(ReservationListScope::properties([$this->ridge, $this->river]), $filters))->toBe(['RIDGE-TODAY', 'RIVER-TOMORROW']);
});

test('the status counts follow each property\'s dates', function () {
    scopeBooking($this->ridge, 'RIDGE-1', '2026-10-12', '2026-10-14');
    scopeBooking($this->river, 'RIVER-GONE', '2026-10-09', '2026-10-12', ReservationStatus::Cancelled);
    scopeBooking($this->river, 'RIVER-1', '2026-10-11', '2026-10-13');
    $filters = new ReservationListFiltersData(stayMode: 'default', stayFrom: '2026-10-12');
    $scope = ReservationListScope::properties([$this->ridge, $this->river], [$this->river->id => -1]);

    expect($this->directory->statusCounts($scope, $filters))->toEqual([ReservationStatus::Confirmed->value => 2, ReservationStatus::Cancelled->value => 1]);
});

test('room rows list the rooms of every property with its own date', function () {
    scopeBooking($this->ridge, 'RIDGE-1', '2026-10-12', '2026-10-14');
    scopeBooking($this->river, 'RIVER-1', '2026-10-11', '2026-10-13');
    scopeBooking($this->river, 'RIVER-LATER', '2026-10-12', '2026-10-14');
    $filters = new ReservationListFiltersData(rule: ReservationViewRule::Arrivals, stayMode: 'custom', stayFrom: '2026-10-12', stayTo: '2026-10-12', groupBy: ReservationGrouping::RoomType);
    $scope = ReservationListScope::properties([$this->ridge, $this->river], [$this->river->id => -1]);

    $rows = $this->directory->all($scope, $filters);

    expect($rows->pluck('reference')->sort()->values()->all())->toBe(['RIDGE-1', 'RIVER-1'])
        ->and($rows->pluck('row_unit_id')->filter()->count())->toBe(2);
});

test('the list query count does not grow with the properties once their features are read', function () {
    foreach ([$this->ridge, $this->river, $this->other] as $index => $property) {
        scopeBooking($property, "REF-{$index}", '2026-10-12', '2026-10-14');
    }

    $filters = new ReservationListFiltersData(stayMode: 'custom', stayFrom: '2026-10-12');
    $queries = function (ReservationListScope $scope) use ($filters): int {
        $this->directory->all($scope, $filters);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->directory->all($scope, $filters);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($queries(ReservationListScope::properties([$this->ridge, $this->river, $this->other], [$this->river->id => -1, $this->other->id => 2])))
        ->toBe($queries(ReservationListScope::of($this->ridge)));
});

test('a scope with no property lists nothing', function () {
    scopeBooking($this->ridge, 'RIDGE-1', '2026-10-12', '2026-10-14');
    $filters = new ReservationListFiltersData(stayMode: 'custom', stayFrom: '2026-10-12');

    expect(scopeReferences(ReservationListScope::properties([]), $filters))->toBe([])
        ->and($this->directory->count(ReservationListScope::properties([]), $filters))->toBe(0);
});
