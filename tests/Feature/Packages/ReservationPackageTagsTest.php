<?php

use App\Actions\Packages\CancelLinkedPackageStay;
use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Reservations\ChangeNightPrice;
use App\Models\Reservation;
use App\Models\TransactionCode;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/PackageSetup.php';

test('the partner lodge list names the package and where the room is billed', function () {
    $setup = packageBookingSetup();
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));

    $this->actingAs($setup['manager'])->get(route('reservations.index', $setup['sepilok']->code))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.package.name', '5D4N Wildlife')
        ->where('reservations.data.0.package.detail', "Room billed at {$setup['kinabatangan']->name} · {$result->seller->reference}"));
});

test('the selling lodge list names the package and its other stays in order, leaving a cancelled partner stay out', function () {
    $setup = packageBookingSetup();
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));
    $list = fn () => $this->actingAs($setup['manager'])->get(route('reservations.index', $setup['kinabatangan']->code));

    $list()->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.package.name', '5D4N Wildlife')
        ->where('reservations.data.0.package.detail', "Also at Hotel Sixty3, {$setup['sepilok']->name}"));

    app(CancelLinkedPackageStay::class)($setup['manager'], $result->seller, $result->partners[0]->id);

    $list()->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.package.detail', 'Also at Hotel Sixty3'));
});

test('a reservation that is not part of a package has no package line', function () {
    $setup = packageBookingSetup();
    assignUnit($setup['sepilok'], $setup['roomTypes']['sepilok']);

    $this->actingAs($setup['manager'])->get(route('reservations.index', $setup['sepilok']->code))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.package', null));
});

test('the reservation page leaves out the price the package set at booking', function () {
    $setup = packageBookingSetup();
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));
    $page = fn (Reservation $reservation) => $this->actingAs($setup['manager'])->get(route('reservations.show', [$reservation->property->code, $reservation]));

    foreach ([$result->seller, $result->partners[0]] as $reservation) {
        $page($reservation)->assertInertia(fn (Assert $page) => $page->where('unit.hasPriceOverride', false));
    }

    TransactionCode::factory()->system()->create(['property_id' => $setup['kinabatangan']->id]);
    $unit = $result->seller->units()->sole();
    $changed = app(ChangeNightPrice::class)($setup['manager'], $unit, [$unit->nights()->first()], '50.00', 'Late checkout fee');
    expect($changed->refusal)->toBeNull();

    $page($result->seller)->assertInertia(fn (Assert $page) => $page
        ->where('unit.hasPriceOverride', true)
        ->where('unit.priceOverrideReason', 'Late checkout fee'));
});

test('a package price staff changed at booking still shows its reason on the seller', function () {
    $setup = packageBookingSetup();
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup, ['overrideTotal' => '1200.00', 'overrideReason' => 'Repeat agent']));

    $this->actingAs($setup['manager'])->get(route('reservations.show', [$setup['kinabatangan']->code, $result->seller]))->assertInertia(fn (Assert $page) => $page
        ->where('unit.hasPriceOverride', true)
        ->where('unit.priceOverrideReason', 'Repeat agent'));
});
