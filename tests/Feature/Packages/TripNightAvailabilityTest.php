<?php

require_once __DIR__.'/../Support/PackageSetup.php';

test('a trip row reads the free units of each night at the other lodge', function () {
    $setup = packageBookingSetup();
    $roomType = $setup['roomTypes']['kinabatangan'];
    groupArrival($setup['kinabatangan'], $roomType);

    $this->actingAs($setup['manager'])
        ->getJson(route('reservations.night-availability', ['property' => $setup['kinabatangan']->code, 'from' => '2026-10-14', 'to' => '2026-10-17']))
        ->assertOk()
        ->assertExactJson([(string) $roomType->id => ['2026-10-14' => 2, '2026-10-15' => 2, '2026-10-16' => 3]]);
});

test('a lodge the user cannot manage does not answer', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['sepilokOwner'])
        ->getJson(route('reservations.night-availability', ['property' => $setup['kinabatangan']->code, 'from' => '2026-10-14', 'to' => '2026-10-17']))
        ->assertNotFound();
});

test('more than three months is refused', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['manager'])
        ->getJson(route('reservations.night-availability', ['property' => $setup['sepilok']->code, 'from' => '2026-10-14', 'to' => '2027-02-14']))
        ->assertJsonValidationErrors('to');
});
