<?php

use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Enums\TransportDirection;
use App\Features\Transportation;
use App\Models\BoatDeparture;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\TransportCrewMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/BoatRouteHelpers.php';

/**
 * An owner of a property with the Boats feature on.
 *
 * @return array{owner: User, property: Property}
 */
function boatCrewSetup(): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    Feature::for($property)->activate(Transportation::class, ['boat']);

    return ['owner' => $owner, 'property' => $property];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function boatCrewDeparturePayload(array $overrides = []): array
{
    return array_merge([
        'direction' => TransportDirection::In->value,
        'leaves_at' => '09:00',
        'arrives_at' => '09:45',
    ], $overrides);
}

test('a departure saves one in charge and several assistants', function () {
    ['owner' => $owner, 'property' => $property] = boatCrewSetup();
    [$awang, $daus, $din] = TransportCrewMember::factory()->for($property)->count(3)->sequence(['name' => 'Awang'], ['name' => 'Daus'], ['name' => 'Din'])->create();

    $this->actingAs($owner)->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload([
        'in_charge_id' => $awang->id,
        'assistant_ids' => [$daus->id, $din->id],
    ]))->assertSessionHasNoErrors();

    $departure = BoatDeparture::query()->sole();
    expect($departure->crew->pluck('name')->all())->toBe(['Awang', 'Daus', 'Din'])
        ->and($departure->crew->first()->pivot->in_charge)->toBeTrue()
        ->and($departure->crew->where('pivot.in_charge', true))->toHaveCount(1);

    // Change who is in charge: the old skipper becomes an assistant, with one in charge row throughout.
    $this->put(route('settings.transportation.routes.departures.update', [$property->code, $departure->transport_route_id, $departure]), boatCrewDeparturePayload([
        'in_charge_id' => $daus->id,
        'assistant_ids' => [$awang->id],
    ]))->assertSessionHasNoErrors();

    $departure->load('crew');
    expect($departure->crew->pluck('name')->all())->toBe(['Daus', 'Awang'])
        ->and($departure->crew->first()->pivot->in_charge)->toBeTrue();

    $this->get(route('settings.transportation.routes.schedule', [$property->code, boatRoute($property)]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('departures.0.inChargeId', $daus->id)
            ->where('departures.0.assistantIds', [$awang->id])
            ->where('departures.0.crewNames', ['Daus', 'Awang'])
            ->has('crew', 3));

    // A save without crew fields keeps the crew (the Available switch).
    $this->put(route('settings.transportation.routes.departures.update', [$property->code, $departure->transport_route_id, $departure]), boatCrewDeparturePayload(['active' => false]))
        ->assertSessionHasNoErrors();
    expect($departure->refresh()->crew()->count())->toBe(2);

    // Clearing the person in charge clears the crew.
    $this->put(route('settings.transportation.routes.departures.update', [$property->code, $departure->transport_route_id, $departure]), boatCrewDeparturePayload(['in_charge_id' => '', 'assistant_ids' => []]))
        ->assertSessionHasNoErrors();
    expect($departure->crew()->count())->toBe(0);
});

test('the database allows only one in charge per departure', function () {
    $property = Property::factory()->create();
    $departure = BoatDeparture::factory()->for($property)->create();
    [$awang, $daus] = TransportCrewMember::factory()->for($property)->count(2)->create();

    DB::table('transport_departure_crew')->insert(['transport_departure_id' => $departure->id, 'transport_crew_id' => $awang->id, 'in_charge' => true]);

    expect(fn () => DB::table('transport_departure_crew')->insert(['transport_departure_id' => $departure->id, 'transport_crew_id' => $daus->id, 'in_charge' => true]))
        ->toThrow(QueryException::class);
});

test('assistants need someone in charge, and the assistants cannot repeat', function () {
    ['owner' => $owner, 'property' => $property] = boatCrewSetup();
    [$awang, $daus] = TransportCrewMember::factory()->for($property)->count(2)->create();

    $this->actingAs($owner)
        ->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload(['assistant_ids' => [$daus->id]]))
        ->assertSessionHasErrors('assistant_ids');

    $this->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload(['in_charge_id' => $awang->id, 'assistant_ids' => [$daus->id, $daus->id]]))
        ->assertSessionHasErrors('assistant_ids.0');

    expect(BoatDeparture::query()->count())->toBe(0);
});

test('unavailable crew and crew of another property cannot be picked, but a current pick is kept', function () {
    ['owner' => $owner, 'property' => $property] = boatCrewSetup();
    $awang = TransportCrewMember::factory()->for($property)->create();
    $razak = TransportCrewMember::factory()->for($property)->inactive()->create();
    $stranger = TransportCrewMember::factory()->create();

    $this->actingAs($owner);
    $this->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload(['in_charge_id' => $razak->id]))
        ->assertSessionHasErrors('in_charge_id');
    $this->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload(['in_charge_id' => $stranger->id]))
        ->assertSessionHasErrors('in_charge_id');
    $this->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload(['in_charge_id' => $awang->id, 'assistant_ids' => [$stranger->id]]))
        ->assertSessionHasErrors('assistant_ids.0');
    expect(BoatDeparture::query()->count())->toBe(0);

    $this->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload(['in_charge_id' => $awang->id, 'assistant_ids' => [$razak->id]]))
        ->assertSessionHasErrors('assistant_ids.0');

    // A person turned off after being picked stays on the departure when it is saved again.
    $this->post(route('settings.transportation.routes.departures.store', [$property->code, boatRoute($property)]), boatCrewDeparturePayload(['in_charge_id' => $awang->id]))
        ->assertSessionHasNoErrors();
    $departure = BoatDeparture::query()->sole();
    $awang->update(['active' => false]);

    $this->put(route('settings.transportation.routes.departures.update', [$property->code, $departure->transport_route_id, $departure]), boatCrewDeparturePayload(['pickup_point' => 'Jetty', 'in_charge_id' => $awang->id, 'assistant_ids' => []]))
        ->assertSessionHasNoErrors();
    expect($departure->crew()->pluck('transport_crew.id')->all())->toBe([$awang->id]);
});

test('the charter charge is on the fares tab and saves there', function () {
    ['owner' => $owner, 'property' => $property] = boatCrewSetup();
    $item = ChargeItem::factory()->for($property)->create(['name' => 'Charter Boat', 'default_amount' => '450.00', 'charging_unit' => ChargingUnit::PerItem]);
    $item->transactionCode->update(['category' => TransactionCategory::Transport]);

    $this->actingAs($owner)->get(route('settings.transportation.fares.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page->component('settings/transportation/fares')->where('charter.chargeItemId', null)->where('charter.options.0.label', 'Charter Boat'));

    $this->put(route('settings.transportation.charter', $property->code), ['charge_item_id' => $item->id])->assertSessionHasNoErrors();

    $this->get(route('settings.transportation.fares.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('charter.chargeItemId', $item->id));
});
