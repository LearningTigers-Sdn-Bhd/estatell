<?php

use App\Actions\Folio\CreateFolio;
use App\Actions\Reservations\SeedConfirmationLetter;
use App\Enums\DefaultRoleEnum;
use App\Enums\Locale;
use App\Enums\PolicyScope;
use App\Enums\PropertyType;
use App\Enums\SystemTransactionCode;
use App\Enums\TermsDocumentKind;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\Company;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RatePlanInclusion;
use App\Models\RegistrationCardTerms;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomRevenuePolicy;
use App\Models\RoomType;
use App\Models\TermsDocument;
use App\Models\TransactionCode;
use App\Models\UnitGuest;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Reservations\BookingSummary;
use App\Services\Reservations\ConfirmationLetterBuilder;
use App\Services\Reservations\ConfirmationLetterDocument;
use App\Services\Reservations\ConfirmationLetterResolver;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * An owner of a live property with an open business date (2026-10-10), the property's letters seeded (a default "Standard" letter in English and Malay) and
 * a booker named Tan Wei Ming.
 *
 * @return array{user: User, property: Property, reservation: Reservation, room: TransactionCode, letter: TermsDocument}
 */
function clSetup(): array
{
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $property = $user->property;
    $property->forceFill(['status' => 'live'])->save();
    PropertySetting::factory()->for($property)->create(['check_in_time' => '15:00', 'check_out_time' => '12:00']);
    BusinessDate::factory()->create(['property_id' => $property->id]);
    $room = TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $property->id]);
    $setup = ['user' => $user, 'property' => $property, 'reservation' => Reservation::factory()->create(['property_id' => $property->id]), 'room' => $room];
    app(SeedConfirmationLetter::class)($setup['property'], PropertyType::Resort);
    $setup['reservation']->booker->forceFill(['full_name' => 'Tan Wei Ming', 'address_line1' => '12 Jalan Bunga', 'country_code' => 'MY'])->save();
    $setup['letter'] = $setup['property']->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter)->where('is_default', true)->sole();

    return $setup;
}

/** A unit of `$nights` nights from 2026-10-10, each priced at `$amount`. */
function clUnit(Reservation $reservation, int $nights = 1, string $amount = '100.00'): ReservationUnit
{
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
        'arrival_date' => '2026-10-10',
        'departure_date' => CarbonImmutable::parse('2026-10-10')->addDays($nights)->toDateString(),
    ]);
    UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['base_amount' => $amount, 'amount' => $amount]);

    return $unit;
}

function clPay(Reservation $reservation, ReservationUnit $unit, string $amount): void
{
    Payment::factory()->create([
        'folio_id' => app(CreateFolio::class)($reservation, $unit)->id,
        'payment_method_id' => PaymentMethod::factory()->create(['property_id' => $reservation->property_id])->id,
        'amount' => $amount,
    ]);
}

function clPublish(TermsDocument $document, string $body, Locale $locale = Locale::English): void
{
    RegistrationCardTerms::query()->create([
        'property_id' => $document->property_id,
        'terms_document_id' => $document->id,
        'locale' => $locale,
        'version' => (int) $document->versions()->forLocale($locale)->max('version') + 1,
        'body' => $body,
        'published_at' => now(),
    ]);
}

function clDocument(array $setup, ?Locale $locale = null): ConfirmationLetterDocument
{
    $property = $setup['property']->fresh();
    $reservation = $setup['reservation']->fresh();
    $letter = app(ConfirmationLetterResolver::class)->resolve($property, $reservation, $locale);

    return app(ConfirmationLetterBuilder::class)->for($property, $reservation, $letter);
}

/** @return array<string, list<string>> */
function clRows(ConfirmationLetterDocument $document): array
{
    return collect($document->bookingRows)->mapWithKeys(fn (array $row): array => [$row['label'] => $row['lines']])->all();
}

function clUrl(array $setup, array $query = []): string
{
    return route('reservations.confirmation-letter', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id, ...$query]);
}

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

    expect($document->title)->toBe('Booking confirmation')
        ->and($document->fileName)->toBe('booking-confirmation-'.$setup['reservation']->reference.'.pdf')
        ->and($document->recipient)->toBe(['Tan Wei Ming', '12 Jalan Bunga', 'Malaysia'])
        ->and(array_keys(clRows($document)))->toBe(['Arrival', 'Departure', 'Rooms', 'Your ref', 'Total', 'Deposit paid'])
        ->and(clRows($document)['Arrival'])->toBe(['Sat 10 Oct 2026, from 15:00'])
        ->and(clRows($document)['Departure'])->toBe(['Tue 13 Oct 2026, by 12:00 · 3 nights'])
        ->and(clRows($document)['Rooms'][0])->toBe($unit->roomType->name.' · Lee Mei Ling, '.trans_choice(':count adult|:count adults', $unit->adults).' · Breakfast included')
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

    expect(array_keys(clRows($document)))->toBe(['Rooms', 'Deposit paid', 'Balance due', 'Arrival', 'Departure'])
        ->and(clRows($document)['Arrival'])->toBe(['Sat 10 Oct 2026'])
        ->and(clRows($document)['Rooms'][0])->toContain(' · '.$setup['reservation']->units()->first()->ratePlan->name)
        ->and($document->recipient)->toBe([])
        ->and($document->footer)->toBe([
            ['heading' => 'Payment details', 'lines' => ['Pay by transfer.']],
            ['heading' => 'Cancellation policy', 'lines' => ['Free until 2 days before.']],
        ]);
});

test('a company booking prints no price block even when the Layout shows them', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 2);
    $setup['reservation']->forceFill(['company_id' => Company::factory()->for($setup['property'])->create()->id])->save();
    $setup['property']->printSetting->forceFill(['bank_details' => 'Pay by transfer.'])->save();
    $setup['property']->confirmationLetterBlocks()->update(['visible' => true]);

    $document = clDocument($setup);

    expect(array_keys(clRows($document)))->toBe(['Arrival', 'Departure', 'Rooms'])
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

    expect($response->headers->get('content-disposition'))->toContain('inline')->toContain('pengesahan-tempahan-'.$setup['reservation']->reference.'.pdf')
        ->and(app()->getLocale())->toBe('en');

    $this->get(clUrl($setup))->assertOk()->assertHeader('content-disposition', 'inline; filename="booking-confirmation-'.$setup['reservation']->reference.'.pdf"');
});

test('a reservation with no live unit has no letter and no menu item', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1)->forceFill(['status' => 'cancelled'])->save();

    $this->actingAs($setup['user'])->get(clUrl($setup))->assertNotFound();
    $this->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('confirmationLetterLanguages', null));
});

test('the reservation page offers the letter languages, the resolved one first', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 1);
    $setup['reservation']->booker->forceFill(['preferred_locale' => Locale::Malay])->save();

    $this->actingAs($setup['user'])
        ->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('confirmationLetterLanguages.0.value', 'ms')
            ->where('confirmationLetterLanguages.1.value', 'en'));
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

    $this->actingAs($setup['user'])->get($url)->assertOk()->assertHeader('content-disposition', 'inline; filename="pengesahan-tempahan-WA1-0142.pdf"');
    $this->actingAs($frontDesk)->get($url)->assertForbidden();
});
