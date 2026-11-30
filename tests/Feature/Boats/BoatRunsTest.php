<?php

use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Enums\TransportDirection;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\TransportDeparture;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * An owner of a property with the Boats feature on and a Boat in departure at 09:00 from Jetty Pelancongan.
 *
 * @return array{owner: User, property: Property, departure: TransportDeparture}
 */
function boatRunsSetup(): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    Feature::for($property)->activate(Transportation::class, ['boat']);
    $departure = TransportDeparture::factory()->for($property)->create(['direction' => TransportDirection::In, 'leaves_at' => '09:00', 'arrives_at' => '09:45', 'pickup_point' => 'Jetty Pelancongan']);

    return ['owner' => $owner, 'property' => $property, 'departure' => $departure];
}

test('a boat route\'s charter price is an available fare charged once per trip', function () {
    $setup = boatRunsSetup();
    $fare = function (array $attributes) use ($setup): ChargeItem {
        $item = ChargeItem::factory()->for($setup['property'])->create(['default_amount' => '280.00', 'charging_unit' => ChargingUnit::PerItem, ...$attributes]);
        $item->transactionCode->update(['category' => TransactionCategory::Transport]);

        return $item;
    };
    $charter = $fare([]);
    $perGuest = $fare(['charging_unit' => ChargingUnit::PerGuest]);
    $notTransport = ChargeItem::factory()->for($setup['property'])->create(['default_amount' => '280.00', 'charging_unit' => ChargingUnit::PerItem]);
    $route = $setup['departure']->route;
    $url = route('settings.transportation.routes.update', [$setup['property']->code, $route]);
    $row = ['name' => $route->name, 'place' => $route->place];

    $this->actingAs($setup['owner'])->put($url, [...$row, 'private_charge_item_id' => $perGuest->id])->assertSessionHasErrors(['private_charge_item_id' => 'Pick an available fare charged once per trip.']);
    $this->put($url, [...$row, 'private_charge_item_id' => $notTransport->id])->assertSessionHasErrors('private_charge_item_id');
    $this->put($url, [...$row, 'private_charge_item_id' => $charter->id])->assertSessionHasNoErrors();

    expect($route->refresh()->private_charge_item_id)->toBe($charter->id);

    $this->put($url, [...$row, 'private_charge_item_id' => null])->assertSessionHasNoErrors();

    expect($route->refresh()->private_charge_item_id)->toBeNull();
});
