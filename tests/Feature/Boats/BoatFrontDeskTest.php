<?php

use App\Features\Transportation;

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Enums\PageOrientation;
use App\Enums\ReportKey;
use App\Enums\StayType;
use App\Enums\TransportDirection;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransportDeparture;
use App\Models\UnitTransportLeg;
use App\Models\User;
use App\Services\Boats\BoatTimeLabel;
use App\Services\Reports\ReportLayoutResolver;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * @return array{0: User, 1: Property}
 */
function boatDeskSetup(bool $featureOn = true): array
{
    [$user, $property] = reportSetup();

    if ($featureOn) {
        Feature::for($property)->activate(Transportation::class, ['boat']);
    }

    return [$user, $property];
}

/**
 * A unit that arrives and departs on 2026-10-10 with the given times.
 *
 * @param  array<string, mixed>  $attributes
 */
function boatDeskUnit(Property $property, string $arrivalTime, string $departureTime, array $attributes = []): ReservationUnit
{
    return ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $property->id]))->create([
        'property_id' => $property->id,
        'arrival_date' => '2026-10-08',
        'departure_date' => '2026-10-10',
        'arrival_time' => $arrivalTime,
        'departure_time' => $departureTime,
        ...$attributes,
    ]);
}

function boatDeskTrip(ReservationUnit $unit, TransportDirection $direction, ?string $mode = null): void
{
    $factory = UnitTransportLeg::factory()->state([
        'property_id' => $unit->property_id,
        'reservation_unit_id' => $unit->id,
        'direction' => $direction,
    ]);

    $factory = match ($mode) {
        'charter' => $factory->charter(),
        'own' => $factory->own(),
        default => $factory->state(['transport_departure_id' => TransportDeparture::query()->where('property_id', $unit->property_id)->where('direction', $direction)->first()?->id ?? TransportDeparture::factory()->create(['property_id' => $unit->property_id, 'direction' => $direction])->id]),
    };

    $factory->create();
}

test('the label shows the scheduled, charter and own trip times, a dash without a trip and a dash for day use', function () {
    [, $property] = boatDeskSetup();
    $labels = app(BoatTimeLabel::class);

    $scheduled = boatDeskUnit($property, '09:00:00', '10:00:00');
    boatDeskTrip($scheduled, TransportDirection::In);
    $charter = boatDeskUnit($property, '10:30:00', '11:00:00');
    boatDeskTrip($charter, TransportDirection::In, 'charter');
    $own = boatDeskUnit($property, '09:00:00', '11:30:00');
    boatDeskTrip($own, TransportDirection::Out, 'own');
    $none = boatDeskUnit($property, '09:00:00', '10:00:00');
    $dayUse = boatDeskUnit($property, '09:00:00', '10:00:00', ['stay_type' => StayType::DayUse, 'arrival_date' => '2026-10-10', 'departure_date' => '2026-10-10']);
    boatDeskTrip($dayUse, TransportDirection::In);

    $label = fn (ReservationUnit $unit, TransportDirection $direction): string => $labels->forUnit($unit->load('boatTrips'), $direction);

    expect($label($scheduled, TransportDirection::In))->toBe('09:00 boat')
        ->and($label($charter, TransportDirection::In))->toBe('Charter 10:30')
        ->and($label($own, TransportDirection::Out))->toBe('Own 11:30')
        ->and($label($own, TransportDirection::In))->toBe('—')
        ->and($label($none, TransportDirection::In))->toBe('—')
        ->and($label($dayUse, TransportDirection::In))->toBe('—');
});

test('arrivals and departures show the matching trip, in time order, with the boat column', function () {
    [$user, $property] = boatDeskSetup();
    $late = boatDeskUnit($property, '11:30:00', '14:00:00', ['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
    boatDeskTrip($late, TransportDirection::In, 'own');
    $early = boatDeskUnit($property, '09:00:00', '14:00:00', ['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
    boatDeskTrip($early, TransportDirection::In);
    $leaving = boatDeskUnit($property, '09:00:00', '12:15:00');
    boatDeskTrip($leaving, TransportDirection::Out, 'charter');
    $query = 'from=2026-10-10&to=2026-10-10';

    $this->actingAs($user)->get("/p/{$property->code}/reports/guest-list?tab=arrivals&{$query}")->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', fn ($rows) => collect($rows)->map(fn ($row) => [$row['key'], $row['boat']])->all() === [
            [$early->id, '09:00 boat'],
            [$late->id, 'Own 11:30'],
        ])
        ->where('layout.columns', fn ($columns) => collect($columns)->contains(fn ($column) => $column['key'] === 'boat' && $column['visible'])));

    $this->actingAs($user)->get("/p/{$property->code}/reports/guest-list?tab=departures&{$query}")->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', fn ($rows) => collect($rows)->map(fn ($row) => [$row['key'], $row['boat']])->all() === [
            [$leaving->id, 'Charter 12:15'],
        ]));
});

test('Boat not set keeps the arrivals and departures with no trip in their direction, and boats off hides it', function () {
    [$user, $property] = boatDeskSetup();
    $set = boatDeskUnit($property, '09:00:00', '10:00:00', ['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
    boatDeskTrip($set, TransportDirection::In);
    $onlyOut = boatDeskUnit($property, '09:00:00', '10:00:00', ['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
    boatDeskTrip($onlyOut, TransportDirection::Out);
    $leaving = boatDeskUnit($property, '09:00:00', '12:15:00');
    $query = 'from=2026-10-10&to=2026-10-10&no_boat=1';
    $keys = fn ($rows): array => collect($rows)->pluck('key')->all();

    $this->actingAs($user)->get("/p/{$property->code}/reports/guest-list?tab=arrivals&{$query}")->assertInertia(fn (Assert $page) => $page
        ->where('boatNotSet', true)
        ->where('rows.data', fn ($rows) => $keys($rows) === [$onlyOut->id])
        ->where('tabs.0.count', 2));

    $this->get("/p/{$property->code}/reports/guest-list?tab=departures&{$query}")->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', fn ($rows) => $keys($rows) === [$leaving->id]));

    $this->get("/p/{$property->code}/reports/guest-list?tab=in-house&date=2026-10-10&no_boat=1")->assertInertia(fn (Assert $page) => $page->where('boatNotSet', null));

    Feature::for($property)->deactivate(Transportation::class);

    $this->get("/p/{$property->code}/reports/guest-list?tab=arrivals&{$query}")->assertInertia(fn (Assert $page) => $page
        ->where('boatNotSet', null)
        ->where('rows.data', fn ($rows) => count($rows) === 2));
});

test('with boats off the column is out of the layout and no trip is read', function () {
    [$user, $property] = boatDeskSetup(featureOn: false);
    $unit = boatDeskUnit($property, '09:00:00', '10:00:00', ['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
    boatDeskTrip($unit, TransportDirection::In);
    DB::enableQueryLog();

    $this->actingAs($user)->get("/p/{$property->code}/reports/guest-list?tab=arrivals&from=2026-10-10&to=2026-10-10")->assertInertia(fn (Assert $page) => $page
        ->where('layout.columns', fn ($columns) => ! collect($columns)->contains(fn ($column) => $column['key'] === 'boat'))
        ->where('rows.data.0.boat', null));

    expect(collect(DB::getQueryLog())->contains(fn (array $query): bool => str_contains($query['query'], 'unit_transport_legs')))->toBeFalse();
    expect(collect(ReportKey::Departures->columnsFor($property))->pluck('key')->contains('boat'))->toBeFalse();
});

test('a saved layout drops the boat column while boats are off and gets it back in its code place when they are on', function () {
    [$user, $property] = boatDeskSetup(featureOn: false);
    $resolver = app(ReportLayoutResolver::class);
    $draft = fn (Property $property) => array_map(fn ($column): array => ['key' => $column->key, 'visible' => true], ReportKey::Arrivals->columnsFor($property));

    $layout = $resolver->fromDraft($property, ReportKey::Arrivals, PageOrientation::Portrait, [...$draft($property), ['key' => 'boat', 'visible' => true]]);

    expect(array_column($layout->columns, 'key'))->not->toContain('boat');

    $this->actingAs($user)->put("/p/{$property->code}/reports/arrivals/layout", ['orientation' => 'portrait', 'columns' => $draft($property)])->assertSessionHasNoErrors();

    Feature::for($property)->activate(Transportation::class, ['boat']);

    $keys = array_column($resolver->resolve($property, ReportKey::Arrivals)->columns, 'key');

    expect($keys)->toContain('boat')
        ->and($keys)->toBe(array_column(ReportKey::Arrivals->columnsFor($property), 'key'));
});

/**
 * The boat text the reservations list sends for each reservation, by reference.
 *
 * @return array<string, array{0: ?string, 1: ?string}>
 */
function boatDeskCardTexts(User $user, Property $property): array
{
    $texts = [];

    test()->actingAs($user)->get(route('reservations.index', ['property' => $property->code, 'filter' => ['stay' => '2026-10-01,2026-10-31']]))
        ->assertInertia(function (Assert $page) use (&$texts): void {
            $texts = collect($page->toArray()['props']['reservations']['data'])
                ->mapWithKeys(fn (array $row): array => [$row['reference'] => [$row['boatIn'], $row['boatOut']]])
                ->all();
        });

    return $texts;
}

test('the reservations list sends one boat text per side, Mixed for units that differ and nothing for day use or boats off', function () {
    [$user, $property] = boatDeskSetup();

    $single = boatDeskUnit($property, '09:00:00', '11:30:00', ['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15']);
    boatDeskTrip($single, TransportDirection::In);
    boatDeskTrip($single, TransportDirection::Out, 'own');

    $group = Reservation::factory()->create(['property_id' => $property->id]);
    $attributes = ['reservation_id' => $group->id, 'arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15', 'arrival_time' => '09:00:00', 'departure_time' => '11:30:00'];
    $first = ReservationUnit::factory()->create(['property_id' => $property->id, ...$attributes]);
    $second = ReservationUnit::factory()->create(['property_id' => $property->id, ...$attributes]);
    boatDeskTrip($first, TransportDirection::In);
    boatDeskTrip($second, TransportDirection::In);
    boatDeskTrip($first, TransportDirection::Out, 'own');

    $none = boatDeskUnit($property, '09:00:00', '11:30:00', ['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15']);
    $dayUse = boatDeskUnit($property, '09:00:00', '10:00:00', ['stay_type' => StayType::DayUse, 'arrival_date' => '2026-10-12', 'departure_date' => '2026-10-12']);

    $texts = boatDeskCardTexts($user, $property);

    expect($texts[$single->reservation->reference])->toBe(['09:00 boat', 'Own 11:30'])
        ->and($texts[$group->reference])->toBe(['09:00 boat', 'Mixed'])
        ->and($texts[$none->reservation->reference])->toBe(['—', '—'])
        ->and($texts[$dayUse->reservation->reference])->toBe([null, null]);

    Feature::for($property)->deactivate(Transportation::class);
    DB::enableQueryLog();

    expect(boatDeskCardTexts($user, $property)[$single->reservation->reference])->toBe([null, null])
        ->and(collect(DB::getQueryLog())->contains(fn (array $query): bool => str_contains($query['query'], 'unit_transport_legs')))->toBeFalse();
});
