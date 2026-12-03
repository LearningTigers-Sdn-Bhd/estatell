<?php

use App\Enums\DefaultRoleEnum;
use App\Enums\Locale;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\ChargeItem;
use App\Models\Company;
use App\Models\Guest;
use App\Models\PropertyBankAccount;
use App\Models\RatePlan;
use App\Models\RatePlanInclusion;
use App\Models\Reservation;
use App\Models\RoomRevenuePolicy;
use App\Models\RoomType;
use App\Models\TermsDocument;
use App\Models\UnitGuest;
use App\Models\User;
use App\Services\Reservations\BookingSummary;
use App\Services\Reservations\ConfirmationLetterResolver;
use App\Services\Reservations\ConfirmationLetterSheet;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/ConfirmationLetterSetup.php';

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

test('the letter prints the default blocks in order with the booking summary money', function () {
    $setup = clSetup();
    $unit = clUnit($setup['reservation'], 3, '100.00');
    (new UnitGuest)->forceFill(['reservation_unit_id' => $unit->id, 'guest_id' => Guest::factory()->create(['property_id' => $unit->property_id, 'full_name' => 'Lee Mei Ling'])->id, 'is_primary' => true])->save();
    $inclusion = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Breakfast']);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $unit->rate_plan_id, 'charge_item_id' => $inclusion->id]);
    $setup['reservation']->forceFill(['external_reference' => 'BK-559812'])->save();
    clPay($setup['reservation'], $unit, '50.00');
    $summary = app(BookingSummary::class)->for($setup['property']->fresh(), $setup['reservation']->fresh());

    $document = clDocument($setup);

    expect($document->title)->toBe('Confirmation letter')
        ->and($document->fileName)->toBe('confirmation-letter-'.$setup['reservation']->reference.'.pdf')
        ->and($document->recipient)->toBe(['Tan Wei Ming', '12 Jalan Bunga', 'Malaysia'])
        ->and(array_keys(clRows($document)))->toBe(['Arrival', 'Departure', 'Length of stay', 'Rooms', 'Included', 'Your ref', 'Total', 'Deposit paid'])
        ->and(clRows($document)['Arrival'])->toBe(['Saturday, 10 October 2026, from 15:00'])
        ->and(clRows($document)['Departure'])->toBe(['Tuesday, 13 October 2026, by 12:00'])
        ->and(clRows($document)['Length of stay'])->toBe(['3 nights'])
        ->and(clRows($document)['Rooms'])->toBe([$unit->roomType->name.', '.trans_choice(':count adult|:count adults', $unit->adults).' (Lee Mei Ling)'])
        ->and(clRows($document)['Included'])->toBe(['Breakfast'])
        ->and(clRows($document)['Total'])->toBe(['MYR '.number_format((float) $summary->total(), 2)])
        ->and(clRows($document)['Deposit paid'])->toBe(['MYR 50.00'])
        ->and($document->textBefore)->toContain('Tan Wei Ming');
});

test('the Layout order and visibility decide the booking rows and the footer', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 2);
    RoomRevenuePolicy::factory()->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::FirstNight)->create(['property_id' => $setup['property']->id, 'text_en' => 'Free until 2 days before.']);
    $setup['property']->printSetting->forceFill(['bank_details' => 'Pay by transfer.'])->save();
    $blocks = $setup['property']->confirmationLetterBlocks();
    (clone $blocks)->whereIn('block', ['check_in_out_times', 'recipient', 'total_price'])->update(['visible' => false]);
    (clone $blocks)->whereIn('block', ['rate_plan', 'balance_due', 'payment_details'])->update(['visible' => true]);
    (clone $blocks)->where('block', 'rooms')->update(['position' => 0]);
    (clone $blocks)->where('block', 'stay_dates')->update(['position' => 50]);
    (clone $blocks)->where('block', 'payment_details')->update(['position' => 60]);
    (clone $blocks)->where('block', 'cancellation_policy')->update(['position' => 70]);

    $document = clDocument($setup);

    expect(array_keys(clRows($document)))->toBe(['Rooms', 'Rate plan', 'Deposit paid', 'Balance due', 'Arrival', 'Departure', 'Length of stay'])
        ->and(clRows($document)['Arrival'])->toBe(['Saturday, 10 October 2026'])
        ->and(clRows($document)['Rate plan'])->toBe([$setup['reservation']->units()->first()->ratePlan->name])
        ->and($document->recipient)->toBe([])
        ->and($document->footer)->toBe([
            ['block' => 'payment_details', 'heading' => 'Payment details', 'lines' => ['Pay by transfer.']],
            ['block' => 'cancellation_policy', 'heading' => 'Cancellation policy', 'lines' => ['Free until 2 days before.']],
        ]);
});

test('rooms with different plans, inclusions or dates say so on their own lines', function () {
    $setup = clSetup();
    $first = clUnit($setup['reservation'], 2);
    $second = clUnit($setup['reservation'], 3);
    $second->forceFill(['rate_plan_id' => RatePlan::factory()->for($setup['property'])->create(['name' => 'Half board'])->id])->save();
    $inclusion = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Dinner']);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $second->rate_plan_id, 'charge_item_id' => $inclusion->id]);
    $setup['property']->confirmationLetterBlocks()->where('block', 'rate_plan')->update(['visible' => true]);

    $rows = clRows(clDocument($setup));

    expect($rows)->not->toHaveKey('Rate plan')
        ->not->toHaveKey('Included')
        ->and($rows['Rooms'][0])->toContain(', '.$first->ratePlan->name.', ')
        ->and($rows['Rooms'][1])->toEndWith(', Half board, Dinner included')
        ->and(json_encode($rows, JSON_UNESCAPED_UNICODE))->not->toContain('·');
});

test('Main guest off leaves the name out, and hidden Rooms hide the blocks under it', function () {
    $setup = clSetup();
    $unit = clUnit($setup['reservation'], 1);
    (new UnitGuest)->forceFill(['reservation_unit_id' => $unit->id, 'guest_id' => Guest::factory()->create(['property_id' => $unit->property_id, 'full_name' => 'Lee Mei Ling'])->id, 'is_primary' => true])->save();
    $blocks = $setup['property']->confirmationLetterBlocks();
    (clone $blocks)->update(['visible' => true]);
    (clone $blocks)->where('block', 'main_guest')->update(['visible' => false]);

    expect(clRows(clDocument($setup))['Rooms'][0])->not->toContain('Lee Mei Ling');

    (clone $blocks)->where('block', 'rooms')->update(['visible' => false]);

    expect(array_keys(clRows(clDocument($setup))))->not->toContain('Rooms', 'Rate plan', 'Included');
});

test('the bank accounts print without dots', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1);
    PropertyBankAccount::factory()->create(['property_id' => $setup['property']->id, 'bank_name' => 'Maybank', 'account_name' => 'Sand Bay', 'account_number' => '5123', 'swift_code' => null]);
    $setup['property']->confirmationLetterBlocks()->where('block', 'payment_details')->update(['visible' => true]);

    expect(collect(clDocument($setup)->footer)->firstWhere('block', 'payment_details')['lines'])->toContain('Maybank, Sand Bay, 5123');
});

test('a company booking prints no price block even when the Layout shows them', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 2);
    $setup['reservation']->forceFill(['company_id' => Company::factory()->for($setup['property'])->create()->id])->save();
    $setup['property']->printSetting->forceFill(['bank_details' => 'Pay by transfer.'])->save();
    $setup['property']->confirmationLetterBlocks()->update(['visible' => true]);

    $document = clDocument($setup);

    expect(array_keys(clRows($document)))->toBe(['Arrival', 'Departure', 'Length of stay', 'Rooms'])
        ->and(clRows($document)['Rooms'][0])->not->toContain($setup['reservation']->units()->first()->ratePlan->name)
        ->and($document->footer)->toBe([]);
});

test('the booking details line places the box, and without it the box follows the text', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1);
    clPublish($setup['letter'], "Dear {{guest_name}},\n\n{{booking_details}}\n\nSee you on {{arrival_date}} for {{nights}} night.");

    $document = clDocument($setup);

    expect($document->textBefore)->toContain('Dear Tan Wei Ming,')->not->toContain('See you')
        ->and($document->textAfter)->toContain('See you on Saturday, 10 October 2026 for 1 night.');

    clPublish($setup['letter'], 'Thank you, {{guest_name}}. Booking {{reference}}.');

    $document = clDocument($setup);

    expect($document->textBefore)->toContain('Booking '.$setup['reservation']->reference.'.')
        ->and($document->textAfter)->toBe('');
});

test('the letter text prints a guest name as typed, and the times like the booking details', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1);
    $setup['reservation']->booker->forceFill(['full_name' => '*Tan* [Wei](https://example.com) www.example.com'])->save();
    clPublish($setup['letter'], 'Dear {{guest_name}}, check in from {{check_in_time}}, check out by {{check_out_time}}.');

    expect(clDocument($setup)->textBefore)
        ->toContain('Dear *Tan* [Wei](https://example.com) www.example.com, check in from 15:00, check out by 12:00.')
        ->not->toContain('<a ')
        ->not->toContain('<em>');
});

test('a room type letter wins when every live unit shares it, and mixed room types use the default', function () {
    $setup = clSetup();
    $unit = clUnit($setup['reservation'], 1);
    $own = TermsDocument::factory()->for($setup['property'])->letter()->create(['name' => 'Dorm guests']);
    clPublish($own, 'Dorm letter for {{guest_name}}.');
    $unit->roomType->forceFill(['letter_document_id' => $own->id])->save();

    expect(clDocument($setup)->textBefore)->toContain('Dorm letter for Tan Wei Ming.');

    $other = clUnit($setup['reservation'], 1);
    $other->forceFill(['room_type_id' => RoomType::factory()->for($setup['property'])->create()->id])->save();

    expect(clDocument($setup)->textBefore)->not->toContain('Dorm letter');

    $other->forceFill(['status' => 'cancelled'])->save();

    expect(clDocument($setup)->textBefore)->toContain('Dorm letter');
});

test('the language is the requested one, else the booker\'s, else the property default, else the first published', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1);
    $resolve = fn (?Locale $requested = null) => app(ConfirmationLetterResolver::class)->resolve($setup['property']->fresh(), $setup['reservation']->fresh(), $requested);

    expect($resolve()->locale)->toBe(Locale::English)
        ->and($resolve(Locale::Malay)->locale)->toBe(Locale::Malay)
        ->and($resolve(Locale::Malay)->locales)->toBe([Locale::Malay, Locale::English]);

    $setup['property']->settings->forceFill(['default_locale' => Locale::Malay])->save();
    expect($resolve()->locale)->toBe(Locale::Malay);

    $setup['reservation']->booker->forceFill(['preferred_locale' => Locale::English])->save();
    expect($resolve()->locale)->toBe(Locale::English);

    $setup['letter']->versions()->where('locale', Locale::English->value)->delete();
    expect($resolve(Locale::English)->locale)->toBe(Locale::Malay)
        ->and($resolve()->locales)->toBe([Locale::Malay]);
});

test('the PDF prints in the chosen language and puts the app locale back', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 2);

    $response = $this->actingAs($setup['user'])->get(clUrl($setup, ['locale' => 'ms']))->assertOk()->assertHeader('content-type', 'application/pdf');

    expect($response->headers->get('content-disposition'))->toContain('inline')->toContain('surat-pengesahan-'.$setup['reservation']->reference.'.pdf')
        ->and(app()->getLocale())->toBe('en');

    $this->get(clUrl($setup))->assertOk()->assertHeader('content-disposition', 'inline; filename="confirmation-letter-'.$setup['reservation']->reference.'.pdf"');
});

test('a reservation with no live unit has no letter and no menu item', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1)->forceFill(['status' => 'cancelled'])->save();

    $this->actingAs($setup['user'])->get(clUrl($setup))->assertNotFound();
    $this->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('canPrintConfirmationLetter', false));
});

test('the reservation page offers the letter, with the resolved language first in the sheet', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1);
    $setup['reservation']->booker->forceFill(['preferred_locale' => Locale::Malay])->save();

    $this->actingAs($setup['user'])
        ->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('canPrintConfirmationLetter', true));

    $sheet = app(ConfirmationLetterSheet::class)->for($setup['property']->fresh(), $setup['reservation']->fresh(), null, true, true);

    expect(array_column($sheet->locales, 'value'))->toBe(['ms', 'en']);
});

test('a user without reservations.view gets a 403 and another property\'s reservation a 404', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1);
    $stranger = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $other = Reservation::factory()->create(['property_id' => $stranger->property_id]);
    $housekeeper = User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create(['property_id' => $setup['property']->id]);

    $this->actingAs($housekeeper)->get(clUrl($setup))->assertForbidden();
    $this->actingAs($setup['user'])->get(route('reservations.confirmation-letter', ['property' => $setup['property']->code, 'reservation' => $other->id]))->assertNotFound();
});

test('the settings sample PDF prints with the property layout and needs settings.manage', function () {
    $setup = clSetup();
    $frontDesk = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create(['property_id' => $setup['property']->id]);
    $url = route('settings.confirmation-letter.sample', [$setup['property']->code, 'locale' => 'ms']);

    $this->actingAs($setup['user'])->get($url)->assertOk()->assertHeader('content-disposition', 'inline; filename="surat-pengesahan-WA1-0142.pdf"');
    $this->actingAs($frontDesk)->get($url)->assertForbidden();
});
