<?php

use App\Enums\ChargingUnit;
use App\Enums\SystemTransactionCode;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\Reservation;
use App\Models\TransactionCode;
use App\Models\TransportRoute;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/PortalBookingSetup.php';

/**
 * A portal company at a property with Transfers on: a route in with a private price of 120.00 per stay, and a route
 * out with no price.
 *
 * @return array<string, mixed>
 */
function portalTransferSetup(): array
{
    Notification::fake();
    $setup = portalBookingSetup();
    Feature::for($setup['property'])->activate(Transportation::class, ['road']);
    TransactionCode::factory()->for($setup['property'])->system(SystemTransactionCode::RoomRevenue)->create();
    $setup['van'] = ChargeItem::factory()->for($setup['property'])->create(['name' => 'Private van', 'default_amount' => '120.00', 'charging_unit' => ChargingUnit::PerStay]);
    $setup['in'] = TransportRoute::factory()->for($setup['property'])->road()->create(['name' => 'Airport to lodge', 'private_charge_item_id' => $setup['van']->id]);
    $setup['out'] = TransportRoute::factory()->for($setup['property'])->road()->create(['name' => 'Lodge to airport']);

    return $setup;
}

test('the agent sets the road transfers when booking, for every room, and the private van is charged per room', function () {
    $setup = portalTransferSetup();

    $this->actingAs($setup['portalUser'])->get(route('portal.bookings.create', $setup['property']))
        ->assertInertia(fn (Assert $page) => $page->has('transportRoutes', 2));

    portalBook($setup, portalBookingBody($setup, [portalRoomLine($setup, ['rooms' => 2])], [
        'expected_total' => '400.00',
        'legs' => ['road' => ['in' => ['charge_type' => 'private', 'transport_route_id' => $setup['in']->id, 'time' => '09:30', 'flight_number' => 'MH 2610'], 'out' => ['charge_type' => 'included', 'transport_route_id' => $setup['out']->id, 'time' => '12:00']]],
    ]))->assertSessionHasNoErrors();

    $units = Reservation::query()->sole()->units()->get();

    expect($units)->toHaveCount(2)
        ->and(UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('direction', TransportDirection::In)->where('charge_type', TransportChargeType::Private)->count())->toBe(2)
        ->and(UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('direction', TransportDirection::Out)->count())->toBe(2)
        ->and(UnitAddOn::query()->where('charge_item_id', $setup['van']->id)->count())->toBe(2);
});

test('an agent cannot add parts to a transfer', function () {
    $setup = portalTransferSetup();

    portalBook($setup, portalBookingBody($setup, [portalRoomLine($setup)], [
        'legs' => ['road' => [
            'in' => ['charge_type' => 'private', 'transport_route_id' => $setup['in']->id, 'time' => '09:30'],
            'in_parts' => [['charge_type' => 'included', 'transport_route_id' => $setup['out']->id, 'time' => '11:30']],
        ]],
    ]))->assertSessionHasErrors('legs.road.in_parts');

    expect(Reservation::query()->exists())->toBeFalse();
});

test('a route that is turned off refuses the booking with a message for the agent, and Transfers off ignores the picks', function () {
    $setup = portalTransferSetup();
    $setup['in']->update(['active' => false]);
    $body = portalBookingBody($setup, [portalRoomLine($setup)], [
        'legs' => ['road' => ['in' => ['charge_type' => 'private', 'transport_route_id' => $setup['in']->id, 'time' => '09:30']]],
    ]);

    portalBook($setup, $body)->assertSessionHasErrors(['legs.road.in' => 'This transfer route is no longer offered. Pick another or leave it out.']);
    expect(Reservation::query()->exists())->toBeFalse();

    Feature::for($setup['property'])->deactivate(Transportation::class);

    $this->actingAs($setup['portalUser'])->get(route('portal.bookings.create', $setup['property']))
        ->assertInertia(fn (Assert $page) => $page->where('transportRoutes', []));
    portalBook($setup, $body)->assertSessionHasNoErrors();

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->exists())->toBeFalse();
});
