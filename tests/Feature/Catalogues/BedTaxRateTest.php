<?php

use App\Enums\DefaultRoleEnum;
use App\Enums\SellUnit;

require_once __DIR__.'/../Support/TaxWaiverSetup.php';

test('a dorm bed night takes the tax\'s rate per dorm bed', function () {
    $setup = wtSetup();
    $setup['unit']->roomType->update(['sell_unit' => SellUnit::Bed]);
    $setup['tourism']->update(['bed_rate' => '5.00']);

    wtPostNight($setup, '2026-10-12');

    expect(wtLiveTaxes())->toBe(['Service Tax' => '8.00', 'Tourism tax' => '5.00']);
});

test('a rate per dorm bed of 0 leaves dorm beds out, and rooms keep the rate', function () {
    $setup = wtSetup();
    $setup['tourism']->update(['bed_rate' => '0.00']);
    wtPostNight($setup, '2026-10-12');

    expect(wtLiveTaxes())->toBe(['Service Tax' => '8.00', 'Tourism tax' => '10.00']);

    $setup['unit']->roomType->update(['sell_unit' => SellUnit::Bed]);
    wtPostNight($setup, '2026-10-13');

    expect(wtLiveTaxes())->toBe(['Service Tax' => '16.00', 'Tourism tax' => '10.00']);
});

test('with no rate per dorm bed a bed is charged like a room', function () {
    $setup = wtSetup();
    $setup['unit']->roomType->update(['sell_unit' => SellUnit::Bed]);

    wtPostNight($setup, '2026-10-12');

    expect(wtLiveTaxes())->toBe(['Service Tax' => '8.00', 'Tourism tax' => '10.00']);
});

test('the tax form saves a rate per dorm bed only on a flat tax', function () {
    $setup = wtSetup(DefaultRoleEnum::Owner);
    $tax = $setup['tourism'];
    $body = ['name' => 'Tourism tax', 'code' => 'TTX', 'rate_type' => 'flat', 'rate' => '10.00', 'bed_rate' => '0', 'is_inclusive' => false, 'foreign_guests_only' => true, 'collect_at_check_in' => true, 'can_be_waived' => true, 'registration_number' => null, 'enabled' => true];

    $this->actingAs($setup['user'])->put(route('settings.taxes.update', [$setup['property']->code, $tax]), $body)->assertSessionHasNoErrors();
    expect($tax->refresh()->bed_rate)->toBe('0.00');

    $this->actingAs($setup['user'])->put(route('settings.taxes.update', [$setup['property']->code, $setup['sst']]), [...$body, 'name' => 'Service Tax', 'code' => 'SST', 'rate_type' => 'percent', 'rate' => '8.00', 'bed_rate' => '3'])->assertSessionHasNoErrors();
    expect($setup['sst']->refresh()->bed_rate)->toBeNull();
});
