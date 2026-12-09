<?php

use App\Enums\ChargingUnit;
use App\Enums\DefaultRoleEnum;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\Guest;
use App\Models\PropertySetting;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TransportRoute;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Database\Factories\BookingSourceFactory;
use Laravel\Pennant\Feature;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * An owner, a property with Transfers on, two rooms of one type with rates for 20 to 22 Oct, a guest, an airport route
 * in with a shared price of 35.00 per guest, and a route out with no price.
 *
 * @return array<string, mixed>
 */
function bookingTransferSetup(): array
{
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $property = $user->property;
    PropertySetting::factory()->for($property)->create();
    Feature::for($property)->activate(Transportation::class, ['road']);
    $roomType = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->count(2)->create(['room_type_id' => $roomType->id]);
    $plan = RatePlan::factory()->for($property)->create();
    $plan->roomTypes()->attach($roomType);

    foreach (['2026-10-20', '2026-10-21'] as $date) {
        Rate::factory()->create(['rate_plan_id' => $plan->id, 'room_type_id' => $roomType->id, 'date' => $date, 'amount' => '100.00']);
    }

    $shared = ChargeItem::factory()->for($property)->create(['name' => 'Airport shuttle', 'default_amount' => '35.00', 'charging_unit' => ChargingUnit::PerGuest]);

    return [
        'user' => $user,
        'property' => $property,
        'guest' => Guest::factory()->create(['property_id' => $property->id]),
        'line' => ['room_type_id' => $roomType->id, 'rate_plan_id' => $plan->id, 'adults' => 2, 'child_ages' => []],
        'in' => TransportRoute::factory()->for($property)->road()->create(['name' => 'Airport to lodge', 'per_person_charge_item_id' => $shared->id]),
        'out' => TransportRoute::factory()->for($property)->road()->create(['name' => 'Lodge to airport']),
    ];
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function bookingTransferBody(array $setup, array $overrides = []): array
{
    return [
        'booking_source_id' => BookingSourceFactory::directFor($setup['property']->id)->id,
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'guests' => [['guest_id' => $setup['guest']->id]],
        'billing_mode' => 'master_pays',
        'lines' => [$setup['line'], $setup['line']],
        ...$overrides,
    ];
}

test('the booking form sets the transfer in and out on every room, with the shared charge per guest', function () {
    $setup = bookingTransferSetup();

    $this->actingAs($setup['user'])->post(route('reservations.store', $setup['property']->code), bookingTransferBody($setup, [
        'legs' => ['road' => ['in' => ['charge_type' => 'per_person', 'transport_route_id' => $setup['in']->id, 'time' => '14:35', 'flight_number' => 'ak 6231', 'bags' => 2], 'out' => ['charge_type' => 'included', 'transport_route_id' => $setup['out']->id, 'time' => '11:00']]],
    ]))->assertSessionHasNoErrors();

    $units = Reservation::query()->sole()->units()->with('transfers')->get();

    expect($units)->toHaveCount(2);

    foreach ($units as $unit) {
        $in = $unit->transfers->firstWhere('direction', TransportDirection::In);
        $out = $unit->transfers->firstWhere('direction', TransportDirection::Out);

        expect($in->charge_type)->toBe(TransportChargeType::PerPerson)
            ->and($in->pickup_time)->toStartWith('14:35')
            ->and($in->flight_number)->toBe('AK 6231')
            ->and($in->bags)->toBe(2)
            ->and($out->charge_type)->toBe(TransportChargeType::Included)
            ->and(UnitAddOn::query()->where('reservation_unit_id', $unit->id)->sole()->quantity)->toBe(2);
    }
});

test('the booking form adds the parts after a transfer on every room, each with its handover, and names a refused part', function () {
    $setup = bookingTransferSetup();
    $body = fn (int $routeId): array => bookingTransferBody($setup, ['legs' => ['road' => [
        'in' => ['charge_type' => 'per_person', 'transport_route_id' => $setup['in']->id, 'time' => '06:00'],
        'in_parts' => [['charge_type' => 'included', 'transport_route_id' => $routeId, 'time' => '11:30', 'handover_note' => 'Mile 32 Shell station']],
    ]]]);
    $setup['out']->update(['active' => false]);

    $this->actingAs($setup['user'])->post(route('reservations.store', $setup['property']->code), $body($setup['out']->id))
        ->assertSessionHasErrors(['legs.road.in_parts.0' => 'Pick an available route.']);

    expect(Reservation::query()->exists())->toBeFalse();

    $setup['out']->update(['active' => true]);

    $this->post(route('reservations.store', $setup['property']->code), $body($setup['out']->id))->assertSessionHasNoErrors();

    $parts = UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('part', 2)->get();

    expect($parts)->toHaveCount(2)
        ->and($parts->pluck('handover_note')->unique()->all())->toBe(['Mile 32 Shell station'])
        ->and($parts->pluck('transport_route_id')->unique()->all())->toBe([$setup['out']->id])
        ->and(UnitTransportLeg::query()->where('part', 1)->count())->toBe(2);
});

test('a route turned off refuses the whole booking on the Transfer in field', function () {
    $setup = bookingTransferSetup();
    $setup['out']->update(['active' => false]);

    $this->actingAs($setup['user'])->post(route('reservations.store', $setup['property']->code), bookingTransferBody($setup, [
        'legs' => ['road' => ['in' => ['charge_type' => 'per_person', 'transport_route_id' => $setup['out']->id, 'time' => '14:35']]],
    ]))->assertSessionHasErrors(['legs.road.in' => 'Pick an available route.']);

    expect(Reservation::query()->exists())->toBeFalse()
        ->and(UnitTransportLeg::query()->ofMode(TransportMode::Road)->exists())->toBeFalse();
});

test('the transfer fields are checked, and ignored while the Transfers feature is off', function () {
    $setup = bookingTransferSetup();
    $url = route('reservations.store', $setup['property']->code);

    $this->actingAs($setup['user'])->post($url, bookingTransferBody($setup, [
        'legs' => ['road' => ['in' => ['charge_type' => 'per_person', 'flight_number' => 'AK-6231']]],
    ]))->assertSessionHasErrors(['legs.road.in.transport_route_id', 'legs.road.in.time', 'legs.road.in.flight_number']);

    $this->get(route('reservations.new', $setup['property']->code))
        ->assertInertia(fn ($page) => $page->where('transportRoutes.0.name', 'Airport to lodge'));

    Feature::for($setup['property'])->deactivate(Transportation::class);

    $this->post($url, bookingTransferBody($setup, [
        'legs' => ['road' => ['in' => ['charge_type' => 'per_person', 'transport_route_id' => $setup['in']->id, 'time' => '14:35']]],
    ]))->assertSessionHasNoErrors();

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->exists())->toBeFalse();

    $this->get(route('reservations.new', $setup['property']->code))
        ->assertInertia(fn ($page) => $page->where('transportRoutes', []));
});

test('add unit copies the first room\'s road legs, and skips one whose route is turned off', function () {
    $setup = bookingTransferSetup();

    $this->actingAs($setup['user'])->post(route('reservations.store', $setup['property']->code), bookingTransferBody($setup, [
        'lines' => [$setup['line']],
        'legs' => ['road' => [
            'in' => ['charge_type' => 'per_person', 'transport_route_id' => $setup['in']->id, 'time' => '14:35', 'flight_number' => 'AK 6231', 'bags' => 2],
            'out' => ['charge_type' => 'included', 'transport_route_id' => $setup['out']->id, 'time' => '11:00'],
        ]],
    ]))->assertSessionHasNoErrors();

    $reservation = Reservation::query()->sole();
    $setup['out']->update(['active' => false]);

    $this->post(route('reservations.units.store', ['property' => $setup['property']->code, 'reservation' => $reservation->id]), [
        ...$setup['line'],
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
    ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Unit added. Transfer out was skipped. It is no longer available.']);

    $copy = $reservation->units()->latest('id')->first()->transfers()->sole();

    expect($copy->direction)->toBe(TransportDirection::In)
        ->and($copy->transport_route_id)->toBe($setup['in']->id)
        ->and($copy->pickup_time)->toStartWith('14:35')
        ->and($copy->flight_number)->toBe('AK 6231')
        ->and($copy->bags)->toBe(2);
});
