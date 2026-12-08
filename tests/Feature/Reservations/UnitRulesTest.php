<?php

use App\Data\Reports\ReportFilters;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Reports\InHouseReport;
use App\Services\Reservations\UnitRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
    $this->property = Property::factory()->create();

    $unit = fn (string $arrival, string $departure, ?Closure $state = null): ReservationUnit => ($state === null ? ReservationUnit::factory() : $state(ReservationUnit::factory()))
        ->for(Reservation::factory()->create(['property_id' => $this->property->id]))
        ->create(['arrival_date' => $arrival, 'departure_date' => $departure]);

    $this->units = [
        'arriving' => $unit('2026-10-10', '2026-10-12'),
        'arrived' => $unit('2026-10-10', '2026-10-12', fn (Factory $factory) => $factory->checkedIn()),
        'staying' => $unit('2026-10-08', '2026-10-12', fn (Factory $factory) => $factory->checkedIn()),
        'leaving' => $unit('2026-10-08', '2026-10-10', fn (Factory $factory) => $factory->checkedIn()),
        'left' => $unit('2026-10-08', '2026-10-10', fn (Factory $factory) => $factory->checkedOut()),
        'cancelled' => $unit('2026-10-10', '2026-10-12', fn (Factory $factory) => $factory->cancelled()),
        'day_use' => $unit('2026-10-10', '2026-10-10', fn (Factory $factory) => $factory->dayUse('2026-10-10')->checkedIn()),
    ];
    ReservationUnit::factory()->for(Reservation::factory())->create(['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
});

/**
 * @param  Builder<ReservationUnit>  $query
 * @return list<string>
 */
function ruleUnits(Builder $query): array
{
    $names = array_flip(array_map(fn (ReservationUnit $unit): int => $unit->id, test()->units));

    return collect($query->pluck('reservation_units.id'))->map(fn (int $id): string => $names[$id])->sort()->values()->all();
}

test('each rule picks its units on one date', function () {
    $rules = app(UnitRules::class);
    $day = '2026-10-10';

    expect(ruleUnits($rules->arriving($this->property, $day, $day)))->toBe(['arrived', 'arriving', 'day_use'])
        ->and(ruleUnits($rules->departing($this->property, $day, $day)))->toBe(['day_use', 'leaving', 'left'])
        ->and(ruleUnits($rules->staying($this->property, $day, $day)))->toBe(['arrived', 'day_use', 'staying'])
        ->and(ruleUnits($rules->all($this->property, $day, $day)))->toBe(['arrived', 'arriving', 'cancelled', 'day_use', 'staying']);
});

test('an open end leaves that side of the range open', function () {
    $rules = app(UnitRules::class);

    expect(ruleUnits($rules->staying($this->property, null, '2026-10-09')))->toBe(['leaving', 'left', 'staying'])
        ->and(ruleUnits($rules->departing($this->property, '2026-10-11', null)))->toBe(['arrived', 'arriving', 'staying']);
});

test('the in house tab and the in-house report pick the same units on the business date', function () {
    $user = User::factory()->for($this->property)->withPermissions(['reservations.view'])->create();
    $reportUnits = app(InHouseReport::class)->query($this->property, new ReportFilters('2026-10-10', '2026-10-10'))->get();

    $this->actingAs($user)->get(route('reservations.index', ['property' => $this->property->code, 'filter' => ['status' => 'in_house']]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('reservations.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === $reportUnits->pluck('reservation_id')->unique()->sort()->values()->all())
            ->where('statusCounts.3.count', 3));
});
