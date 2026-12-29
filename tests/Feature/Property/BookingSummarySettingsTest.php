<?php

use App\Enums\BookingSummaryTitle;
use App\Enums\ConfirmationLetterTitle;
use App\Enums\DefaultRoleEnum;
use App\Enums\DocumentDetailLevel;
use App\Models\Property;
use App\Models\PropertyBankAccount;
use App\Models\User;
use App\Services\Folio\DocumentLineOptions;
use App\Services\Property\PrintProfile;
use App\Services\Property\SampleDocument;
use Brick\Money\Currency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PrintingSetup.php';
require_once __DIR__.'/../Support/NavigationHelpers.php';

test('new properties get the booking summary settings with their defaults', function () {
    [, $property] = printingProperty();
    $settings = $property->bookingSummarySetting->refresh();

    expect($settings->show_unit_on_lines)->toBeTrue()
        ->and($settings->detail_level)->toBe(DocumentDetailLevel::Standard)
        ->and($settings->tax_breakdown)->toBeTrue()
        ->and($settings->show_tax_columns)->toBeFalse()
        ->and($settings->show_amount_in_words)->toBeFalse()
        ->and($settings->show_cancellation_policy)->toBeTrue()
        ->and($settings->show_payment_details)->toBeTrue()
        ->and($settings->show_bill_to_address)->toBeTrue()
        ->and($settings->show_company_tax_numbers)->toBeTrue();
});

test('the migration copies the switches the booking summary shared with the invoices', function () {
    $property = Property::factory()->create();
    $migration = require database_path('migrations/2026_12_02_082140_create_booking_summary_settings_table.php');
    $migration->down();

    DB::table('print_settings')->where('property_id', $property->id)->update([
        'show_unit_on_lines' => false, 'nightly_breakdown' => true, 'tax_breakdown' => false,
        'show_amount_in_words' => true, 'show_cancellation_policy' => false,
    ]);

    $migration->up();

    $settings = $property->bookingSummarySetting()->sole();

    expect($settings->show_unit_on_lines)->toBeFalse()
        ->and($settings->nightly_breakdown)->toBeTrue()
        ->and($settings->tax_breakdown)->toBeFalse()
        ->and($settings->show_amount_in_words)->toBeTrue()
        ->and($settings->show_cancellation_policy)->toBeFalse()
        ->and($settings->show_payment_details)->toBeTrue()
        ->and(Schema::hasColumn('print_settings', 'show_cancellation_policy'))->toBeFalse();
});

test('the default title migration keeps the booking summary title of existing properties', function () {
    $existing = Property::factory()->create();
    $migration = require database_path('migrations/2026_12_03_120000_change_the_default_document_titles.php');
    $migration->down();
    $existing->bookingSummarySetting()->update(['title' => 'booking_summary']);
    $existing->confirmationLetterSetting()->update(['title' => 'booking_confirmation']);

    $migration->up();

    expect($existing->bookingSummarySetting()->sole()->title)->toBe(BookingSummaryTitle::BookingSummary)
        ->and($existing->confirmationLetterSetting()->sole()->title)->toBe(ConfirmationLetterTitle::ConfirmationLetter)
        ->and(Property::factory()->create()->bookingSummarySetting->title)->toBe(BookingSummaryTitle::ProformaInvoice);
});

test('the detail level migration keeps every booking summary as it printed', function () {
    $nightly = Property::factory()->create();
    $merged = Property::factory()->create();
    $migration = require database_path('migrations/2026_12_02_203859_replace_nightly_breakdown_with_detail_level_on_booking_summary_settings_table.php');
    $migration->down();

    DB::table('booking_summary_settings')->where('property_id', $nightly->id)->update(['nightly_breakdown' => true]);

    $migration->up();

    expect($nightly->bookingSummarySetting()->sole()->detail_level)->toBe(DocumentDetailLevel::Detailed)
        ->and($merged->bookingSummarySetting()->sole()->detail_level)->toBe(DocumentDetailLevel::Standard)
        ->and(Schema::hasColumn('booking_summary_settings', 'nightly_breakdown'))->toBeFalse();
});

test('each tab saves only its own switches and the change logs the changed fields', function () {
    [$owner, $property] = printingProperty();

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'booking-summary'), ['show_cancellation_policy' => false, 'show_payment_details' => true, 'show_bill_to_address' => true, 'show_company_tax_numbers' => false])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'booking-summary'), ['detail_level' => 'summary', 'show_unit_on_lines' => true, 'tax_breakdown' => true, 'show_amount_in_words' => false])
        ->assertSessionHasNoErrors();

    $settings = $property->bookingSummarySetting->refresh();
    $changes = Activity::query()->where('event', 'booking_summary_settings.updated')->orderBy('id')->get()->map(fn (Activity $activity) => $activity->properties['changed'])->all();

    expect($settings->show_cancellation_policy)->toBeFalse()
        ->and($settings->show_company_tax_numbers)->toBeFalse()
        ->and($settings->detail_level)->toBe(DocumentDetailLevel::Summary)
        ->and($property->printSetting->refresh()->nightly_breakdown)->toBeFalse()
        ->and($changes)->toBe([['show_cancellation_policy', 'show_company_tax_numbers'], ['detail_level']]);

    $this->actingAs($owner)->put(printSettingsUrl($property, 'booking-summary'), ['detail_level' => 'summary'])->assertSessionHasNoErrors();

    expect(Activity::query()->where('event', 'booking_summary_settings.updated')->count())->toBe(2);
});

test('staff pick the title from the fixed list', function () {
    [$owner, $property] = printingProperty();

    expect($property->bookingSummarySetting->refresh()->title)->toBe(BookingSummaryTitle::ProformaInvoice);

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'booking-summary'), ['title' => 'booking_summary', 'show_cancellation_policy' => true, 'show_payment_details' => true])
        ->assertSessionHasNoErrors();

    expect($property->bookingSummarySetting->refresh()->title)->toBe(BookingSummaryTitle::BookingSummary)
        ->and(Activity::query()->where('event', 'booking_summary_settings.updated')->sole()->properties['changed'])->toBe(['title']);

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'booking-summary'), ['title' => 'tax_invoice'])
        ->assertSessionHasErrors(['title']);
});

test('the switches are validated', function () {
    [$owner, $property] = printingProperty();

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'booking-summary'), ['detail_level' => 'per_guest', 'tax_breakdown' => 'maybe', 'show_payment_details' => 'yes please'])
        ->assertSessionHasErrors(['detail_level', 'tax_breakdown', 'show_payment_details']);
});

test('the booking summary routes need settings.manage, the property and Basics', function () {
    [$owner, $property] = printingProperty();
    $frontDesk = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create(['property_id' => $property->id]);
    $other = Property::factory()->create();

    $this->actingAs($frontDesk)->get(printSettingsUrl($property, 'booking-summary'))->assertForbidden();
    $this->actingAs($frontDesk)->put(printSettingsUrl($property, 'booking-summary'), ['tax_breakdown' => true])->assertForbidden();
    $this->actingAs($owner)->get(printSettingsUrl($other, 'booking-summary'))->assertNotFound();

    $property->bookingSummarySetting()->delete();

    $this->actingAs($owner)->get(printSettingsUrl($property, 'booking-summary/details'))->assertRedirect(route('settings.edit', $property->code));
    $this->actingAs($owner)->put(printSettingsUrl($property->refresh(), 'booking-summary'), ['tax_breakdown' => true])->assertNotFound();
    $this->actingAs($owner)->get(printSettingsUrl($property, 'booking-summary/sample'))->assertNotFound();
});

test('both tabs send the switches, the print look, the bank accounts and the menu item', function (string $path, string $tab) {
    [$owner, $property] = printingProperty();
    $property->printSetting->update(['bank_details' => 'Maybank 5141', 'table_style' => 'shaded']);
    $property->bookingSummarySetting->update(['show_amount_in_words' => true]);
    PropertyBankAccount::factory()->for($property)->create(['bank_name' => 'Maybank', 'account_name' => 'Seaview Hospitality Sdn Bhd', 'account_number' => '5123 4567 8901']);
    PropertyBankAccount::factory()->for($property)->inactive()->create();

    $this->actingAs($owner)
        ->get(printSettingsUrl($property, $path))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/booking-summary/edit')
            ->where('tab', $tab)
            ->where('settings.showAmountInWords', true)
            ->where('settings.showPaymentDetails', true)
            ->where('settings.title', 'proforma_invoice')
            ->where('settings.showBillToAddress', true)
            ->where('titles.0', ['value' => 'proforma_invoice', 'label' => 'Proforma invoice', 'description' => 'The default. For guests, companies and agents that pay before arrival.'])
            ->where('print.tableStyle', 'shaded')
            ->where('print.bankDetails', 'Maybank 5141')
            ->where('bankAccounts', ['Maybank · Seaview Hospitality Sdn Bhd · 5123 4567 8901'])
            ->has('sampleDocument.fonts', 4)
            ->where('sampleDocument.profile.name', $property->name)
            ->where('sampleDocument.currency', 'MYR')
            ->where('sampleDocument.totalInWords', 'Ringgit Malaysia two thousand and four only')
            ->where('navigation.active', 'settings')
            ->tap(fn (Assert $page) => expect(navItem($page, 'settings', 'Booking summary')['active'])->toBeTrue()));
})->with([['booking-summary', 'general'], ['booking-summary/details', 'details']]);

test('the sample booking summary is a PDF that reads the booking summary switches', function () {
    [$owner, $property] = printingProperty();
    $property->printSetting->update(['bank_details' => 'Maybank 5141']);
    $property->bookingSummarySetting->update(['show_amount_in_words' => true]);

    $this->actingAs($owner)
        ->get(printSettingsUrl($property, 'booking-summary/sample'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $render = fn (array $data) => view('pdf.document-sample', [
        'print' => app(PrintProfile::class)->for($property->refresh()),
        'currency' => Currency::of('MYR'),
        'groups' => app(SampleDocument::class)->groups(DocumentLineOptions::forBookingSummary($property->bookingSummarySetting, forPrint: true)),
        'title' => 'Booking summary',
        'notTaxInvoice' => true,
        'bankAccounts' => [],
        ...$data,
    ])->render();

    $html = $render(['words' => true, 'showCancellationPolicy' => true, 'paymentNotes' => 'Maybank 5141']);

    expect($html)->toContain('Qty', 'Unit price', '250.00', '750.00', 'Gross (MYR)', 'Total amount (MYR)')
        ->and($html)->not->toContain('Tax rate')
        ->and($html)->toContain('Not a tax invoice')
        ->and($html)->toContain('Ringgit Malaysia two thousand and four only')
        ->and($html)->toContain('Maybank 5141')
        ->and($html)->toContain('Cancellation policy');

    $html = $render(['words' => false, 'showCancellationPolicy' => false, 'paymentNotes' => null]);

    expect($html)->not->toContain('Cancellation policy')
        ->not->toContain('Payment details')
        ->not->toContain('only');
});

test('the Tax columns switch saves and the sample prints its columns', function () {
    [$owner, $property] = printingProperty();

    $this->actingAs($owner)->put(printSettingsUrl($property, 'booking-summary'), ['show_tax_columns' => true])->assertSessionHasNoErrors();
    $settings = $property->bookingSummarySetting->refresh();
    $this->actingAs($owner)->get(printSettingsUrl($property, 'booking-summary/sample'))->assertOk()->assertHeader('content-type', 'application/pdf');

    $html = view('pdf.document-sample', [
        'print' => app(PrintProfile::class)->for($property->refresh()),
        'currency' => Currency::of('MYR'),
        'groups' => app(SampleDocument::class)->groups(DocumentLineOptions::forBookingSummary($settings, forPrint: true)),
        'title' => 'Proforma invoice',
        'notTaxInvoice' => true,
        'words' => true,
        'showCancellationPolicy' => false,
        'bankAccounts' => [],
        'paymentNotes' => null,
    ])->render();

    expect($settings->show_tax_columns)->toBeTrue()
        ->and($html)->toContain('Total excl. SST', 'Total incl. SST', '810.00', 'Gross (MYR)', '1,800.00', 'Tourism tax (MYR)', 'Balance due (MYR)', '2,004.00');
});
