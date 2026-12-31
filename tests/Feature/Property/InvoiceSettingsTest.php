<?php

use App\Enums\DefaultRoleEnum;
use App\Enums\DocumentDetailLevel;
use App\Models\Property;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PrintingSetup.php';
require_once __DIR__.'/../Support/NavigationHelpers.php';

/** @return array<string, bool> */
function invoiceSwitches(array $overrides = []): array
{
    return [
        'show_unit_on_lines' => true, 'nightly_breakdown' => false, 'tax_breakdown' => true,
        'show_amount_in_words' => false, 'show_signature_lines' => false, 'combine_price_parts' => false,
        ...$overrides,
    ];
}

test('the invoice switches default for new properties', function () {
    [, $property] = printingProperty();
    $settings = $property->printSetting->refresh();

    expect($settings->show_unit_on_lines)->toBeTrue()
        ->and($settings->nightly_breakdown)->toBeFalse()
        ->and($settings->tax_breakdown)->toBeTrue()
        ->and($settings->show_amount_in_words)->toBeFalse()
        ->and($settings->show_signature_lines)->toBeFalse();
});

test('staff save the invoice switches, the booking summary keeps its own, and only changes are logged', function () {
    [$owner, $property] = printingProperty();

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'invoices'), invoiceSwitches(['nightly_breakdown' => true, 'show_signature_lines' => true]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = $property->printSetting->refresh();

    expect($settings->nightly_breakdown)->toBeTrue()
        ->and($settings->show_signature_lines)->toBeTrue()
        ->and($property->bookingSummarySetting->refresh()->detail_level)->toBe(DocumentDetailLevel::Standard)
        ->and(Activity::query()->where('event', 'print_settings.updated')->sole()->properties['changed'])->toBe(['nightly_breakdown', 'show_signature_lines']);

    $this->actingAs($owner)->put(printSettingsUrl($property, 'invoices'), invoiceSwitches(['nightly_breakdown' => true, 'show_signature_lines' => true]))->assertSessionHasNoErrors();

    expect(Activity::query()->where('event', 'print_settings.updated')->count())->toBe(1);
});

test('the invoice switches are validated', function () {
    [$owner, $property] = printingProperty();

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'invoices'), ['nightly_breakdown' => 'maybe'])
        ->assertSessionHasErrors(['show_unit_on_lines', 'nightly_breakdown', 'tax_breakdown', 'show_amount_in_words', 'show_signature_lines']);
});

test('the invoices routes need settings.manage, the property and Basics', function () {
    [$owner, $property] = printingProperty();
    $frontDesk = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create(['property_id' => $property->id]);
    $other = Property::factory()->create();

    $this->actingAs($frontDesk)->get(printSettingsUrl($property, 'invoices'))->assertForbidden();
    $this->actingAs($frontDesk)->put(printSettingsUrl($property, 'invoices'), invoiceSwitches())->assertForbidden();
    $this->actingAs($owner)->get(printSettingsUrl($other, 'invoices'))->assertNotFound();

    $property->printSetting()->delete();

    $this->actingAs($owner)->get(printSettingsUrl($property, 'invoices'))->assertRedirect(route('settings.edit', $property->code));
    $this->actingAs($owner)->put(printSettingsUrl($property->refresh(), 'invoices'), invoiceSwitches())->assertNotFound();
    $this->actingAs($owner)->get(printSettingsUrl($property, 'invoices/sample'))->assertNotFound();
});

test('the invoices page sends the switches and the menu item, and the sample is a PDF', function () {
    [$owner, $property] = printingProperty();
    $property->printSetting->update(['show_signature_lines' => true]);

    $this->actingAs($owner)
        ->get(printSettingsUrl($property, 'invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/invoices/edit')
            ->where('settings.showSignatureLines', true)
            ->has('bankAccounts')
            ->has('sampleDocument.fonts', 4)
            ->where('sampleDocument.profile.name', $property->name)
            ->where('sampleDocument.currency', 'MYR')
            ->where('sampleDocument.totalInWords', 'Ringgit Malaysia two thousand and four only')
            ->where('navigation.active', 'settings')
            ->tap(fn (Assert $page) => expect(navItem($page, 'settings', 'Invoices')['active'])->toBeTrue()));

    $this->actingAs($owner)
        ->get(printSettingsUrl($property, 'invoices/sample'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
