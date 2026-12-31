<?php

use App\Actions\Registration\PrepareRegistrationCard;
use App\Actions\Registration\SaveRegistrationCardDraft;
use App\Actions\Registration\SeedRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Actions\Registration\SignRegistrationCard;
use App\Actions\Registration\VoidRegistrationCard;
use App\Data\Registration\RegistrationCardDraftData;
use App\Data\Registration\SignRegistrationCardData;
use App\Enums\DefaultRoleEnum;
use App\Enums\Locale;
use App\Enums\PropertyType;
use App\Enums\RegistrationCardHeader;
use App\Enums\RegistrationCardScope;
use App\Enums\RegistrationCardStatus;
use App\Enums\TermsDocumentKind;
use App\Enums\UnitStatus;
use App\Models\BookingSource;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RegistrationCard;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Tag;
use App\Models\UnitGuest;
use App\Models\User;
use App\Services\Property\PrintProfile;
use App\Services\Registration\RegistrationCardDocument;
use App\Services\Registration\RegistrationCardDocumentBuilder;
use App\Services\Registration\RegistrationCardLabels;
use App\Services\Registration\RegistrationCardPdf;
use App\Services\Registration\RegistrationCardRequirement;
use App\Services\Registration\RegistrationCardStay;
use App\Services\Registration\TermsRenderer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

const CARD_SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

function cardHtml(Property $property, RegistrationCardDocument $document): string
{
    $property = $property->fresh();

    return view('pdf.registration-card', [
        'document' => $document,
        'print' => app(PrintProfile::class)->for($property),
        'header' => $property->settings->registration_card_header,
    ])->render();
}

/** @return array{owner: User, property: Property, unit: ReservationUnit, unitGuest: UnitGuest, guest: Guest} */
function cardSetup(?User $user = null): array
{
    $owner = $user ?? User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['registration_card_scope' => RegistrationCardScope::PrimaryOnly]);
    app(SeedRegistrationCardFields::class)($property);
    app(SeedRegistrationTerms::class)($property, PropertyType::Hotel);
    $unit = ReservationUnit::factory()->for(Reservation::factory()->for($property))->withNights()->create(['adults' => 2]);
    $unitGuest = UnitGuest::factory()->for($unit)->primary()->create();

    return ['owner' => $owner, 'property' => $property, 'unit' => $unit, 'unitGuest' => $unitGuest, 'guest' => $unitGuest->guest];
}

/** @return list<int> */
function cardTicks(Property $property, Locale $locale = Locale::English): array
{
    $body = $property->termsDocuments()->ofKind(TermsDocumentKind::RegistrationTerms)->where('is_default', true)->firstOrFail()->versions()->forLocale($locale)->orderByDesc('version')->firstOrFail()->body;

    return array_keys(app(TermsRenderer::class)->items($body));
}

/** @return array<string, mixed> */
function cardPayload(array $setup, array $changes = []): array
{
    return [
        'full_name' => 'Aisyah Rahman',
        'nationality_code' => 'MY',
        'phone' => '+60123456789',
        'identity' => ['type' => 'mykad', 'number' => '900101-14-1234'],
        'locale' => 'ms',
        'ticks' => cardTicks($setup['property'], Locale::Malay),
        'signer_name' => 'Aisyah Rahman',
        'signature' => CARD_SIGNATURE,
        ...$changes,
    ];
}

/** The staff card sheet's data, as the reservation page sends it when the sheet opens. */
function cardSheet(array $setup, ?UnitGuest $unitGuest = null): ?array
{
    $url = route('reservations.show', [$setup['property']->code, $setup['unit']->reservation_id, 'card' => ($unitGuest ?? $setup['unitGuest'])->id]);
    test()->get($url)->assertOk();

    return test()->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Partial-Component' => 'reservations/show',
        'X-Inertia-Partial-Data' => 'registrationCard',
        'X-Inertia-Version' => Inertia::getVersion(),
    ])->assertOk()->json('props.registrationCard');
}

function signUrl(array $setup): string
{
    return route('registration.sign', [$setup['property']->code, $setup['unitGuest']]);
}

test('opening the card sheet starts one draft and reuses it', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner']);

    $this->get(route('reservations.show', [$setup['property']->code, $setup['unit']->reservation_id]))
        ->assertInertia(fn (Assert $page) => $page->missing('registrationCard'));

    expect(RegistrationCard::query()->count())->toBe(0);

    $sheet = cardSheet($setup);
    cardSheet($setup);

    expect($sheet['problem'])->toBeNull()
        ->and($sheet['propertyName'])->toBe($setup['property']->name)
        ->and($sheet['header'])->toBe('compact')
        ->and($sheet['look']['fontSize'])->toBe('medium')
        ->and($sheet['identityTypes'])->not->toBeEmpty()
        ->and($sheet['countries'])->not->toBeEmpty()
        ->and($sheet['card']['status']['value'])->toBe('draft')
        ->and($sheet['card']['locale'])->toBe('en')
        ->and($sheet['card']['guestName'])->toBe($setup['guest']->full_name)
        ->and($sheet['card']['fields'][0]['field'])->toBe('full_name')
        ->and($sheet['card']['draftFields'][0])->toBe(['field' => 'full_name', 'group' => 'guest', 'label' => 'Full name', 'value' => $setup['guest']->full_name])
        ->and(RegistrationCard::query()->count())->toBe(1);
});

test('the sheet lists the guests staff can switch to, with their card status', function () {
    $setup = cardSetup();
    $second = UnitGuest::factory()->for($setup['unit'])->create();
    UnitGuest::factory()->for($setup['unit'])->for(Guest::factory()->for($setup['property'])->state(['anonymized_at' => now()]))->create();
    $cancelled = ReservationUnit::factory()->for($setup['unit']->reservation)->withNights()->create(['status' => UnitStatus::Cancelled]);
    UnitGuest::factory()->for($cancelled)->primary()->create();
    cardSetup();

    $this->actingAs($setup['owner']);
    $guests = cardSheet($setup)['guests'];

    expect($guests)->toHaveCount(2)
        ->and($guests[0])->toMatchArray(['value' => (string) $setup['unitGuest']->id, 'label' => $setup['guest']->full_name, 'description' => 'Draft'])
        ->and($guests[1])->toMatchArray(['value' => (string) $second->id, 'label' => $second->guest->full_name, 'description' => 'No card yet'])
        ->and($guests[0]['group'])->toContain($setup['unit']->roomType->name);
});

test('a guest in two unassigned units of one type is told apart by unit', function () {
    $setup = cardSetup();
    $twin = ReservationUnit::factory()->for($setup['unit']->reservation)->for($setup['unit']->roomType)->withNights()->create();
    UnitGuest::factory()->for($twin)->for($setup['guest'])->primary()->create();
    $unitLabel = $setup['unit']->roomType->name.' · Not assigned';

    $this->actingAs($setup['owner']);
    $guests = cardSheet($setup)['guests'];

    expect(array_column($guests, 'group'))->toBe([$unitLabel.' · Unit 1', $unitLabel.' · Unit 2'])
        ->and(array_column($guests, 'label'))->toBe([
            $setup['guest']->full_name.' · '.$unitLabel.' · Unit 1',
            $setup['guest']->full_name.' · '.$unitLabel.' · Unit 2',
        ])
        ->and(array_column($guests, 'description'))->toBe(['Draft', 'No card yet']);
});

test('the old card link opens the reservation with the card sheet', function () {
    $setup = cardSetup();

    $this->actingAs($setup['owner'])
        ->get(route('registration.show', [$setup['property']->code, $setup['unitGuest']]))
        ->assertRedirect(route('reservations.show', [$setup['property']->code, $setup['unit']->reservation_id, 'card' => $setup['unitGuest']->id]));

    expect(RegistrationCard::query()->count())->toBe(0);
});

test('the sheet has no card for another reservation\'s guest or without the sign permission', function () {
    $setup = cardSetup();
    $other = cardSetup();
    $viewer = User::factory()->for($setup['property'])->withPermissions(['reservations.view'])->create();

    $this->actingAs($setup['owner']);
    expect(cardSheet($setup, $other['unitGuest']))->toBeNull();

    $this->actingAs($viewer);
    expect(cardSheet($setup))->toBeNull()
        ->and(RegistrationCard::query()->count())->toBe(0);
});

test('the language in the URL changes the terms and the labels', function () {
    $setup = cardSetup();

    $this->actingAs($setup['owner'])
        ->get(route('registration.guest', [$setup['property']->code, $setup['unitGuest'], 'locale' => 'ms']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('card.locale', 'ms')
            ->where('card.labels.Full name', 'Nama penuh')
            ->where('card.localeOptions.1.value', 'ms')
            ->where('countries', fn ($countries): bool => collect($countries)->firstWhere('value', 'DE')['label'] === 'Jerman'));
});

test('a card page of another property is not found and a user without the permission is refused', function () {
    $setup = cardSetup();
    $other = cardSetup();

    $this->actingAs($setup['owner'])->get(route('registration.show', [$setup['property']->code, $other['unitGuest']]))->assertNotFound();
    $this->post(route('registration.sign', [$setup['property']->code, $other['unitGuest']]), cardPayload($setup))->assertNotFound();
    $this->get(route('registration.guest', [$setup['property']->code, $other['unitGuest']]))->assertNotFound();
    $this->get(route('registration.done', [$setup['property']->code, $other['unitGuest']]))->assertNotFound();
    $this->put(route('registration.update', [$setup['property']->code, $other['unitGuest']]), ['vehicle_plate' => 'X'])->assertNotFound();

    $housekeeping = User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create();
    $this->actingAs($housekeeping)->get(route('registration.show', [$housekeeping->property->code, $setup['unitGuest']]))->assertForbidden();
    $this->get(route('registration.guest', [$housekeeping->property->code, $setup['unitGuest']]))->assertForbidden();
    $this->put(route('registration.update', [$housekeeping->property->code, $setup['unitGuest']]), [])->assertForbidden();
});

test('a cancelled unit cannot have a card', function () {
    $setup = cardSetup();
    $setup['unit']->forceFill(['status' => 'cancelled'])->save();

    $this->actingAs($setup['owner']);
    $sheet = cardSheet($setup);

    expect($sheet['card'])->toBeNull()
        ->and($sheet['problem'])->toBe('This guest cannot have a registration card now.')
        ->and(RegistrationCard::query()->count())->toBe(0);

    $this->get(route('registration.guest', [$setup['property']->code, $setup['unitGuest']]))
        ->assertRedirect(route('reservations.show', [$setup['property']->code, $setup['unit']->reservation_id]));
});

test('signing saves the guest, freezes the snapshot, stores the signature and numbers the card', function () {
    $setup = cardSetup();

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('registration.done', [$setup['property']->code, $setup['unitGuest']]));

    $card = RegistrationCard::query()->sole()->refresh();
    $guest = $setup['guest']->refresh();

    expect($card->status)->toBe(RegistrationCardStatus::Signed)
        ->and($card->number)->not->toBeNull()
        ->and($card->terms->locale)->toBe(Locale::Malay)
        ->and($card->signer_name)->toBe('Aisyah Rahman')
        ->and($card->getFirstMedia(RegistrationCard::SIGNATURE))->not->toBeNull()
        ->and($card->snapshot['locale'])->toBe('ms')
        ->and($card->snapshot['terms']['items'])->each(fn ($item) => $item->ticked_at->not->toBeNull())
        ->and(collect($card->snapshot['fields'])->firstWhere('field', 'full_name')['value'])->toBe('Aisyah Rahman')
        ->and(collect($card->snapshot['fields'])->firstWhere('field', 'identity_document')['value'])->toContain('1234')
        ->and(collect($card->snapshot['fields'])->pluck('field')->all())->not->toContain('rate_per_night')
        ->and($guest->full_name)->toBe('Aisyah Rahman')
        ->and($guest->preferred_locale)->toBe(Locale::Malay)
        ->and($guest->documents()->count())->toBe(1)
        ->and($card->identity_document_id)->toBe($guest->documents()->sole()->id)
        ->and(Activity::query()->where('event', 'registration_card.signed')->count())->toBe(1);
});

test('signing keeps the tags of the guest', function () {
    $setup = cardSetup();
    $setup['guest']->tags()->attach(Tag::factory()->for($setup['property'])->create(['name' => 'Corporate']));

    $this->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup))->assertSessionHasNoErrors();

    expect($setup['guest']->refresh()->full_name)->toBe('Aisyah Rahman')
        ->and($setup['guest']->tags()->pluck('name')->all())->toBe(['Corporate']);
});

test('the signed snapshot does not change when the guest changes later', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup));
    $before = RegistrationCard::query()->sole()->snapshot;

    $setup['guest']->refresh()->update(['full_name' => 'Someone Else']);

    expect(RegistrationCard::query()->sole()->snapshot)->toBe($before);
});

test('a signed card cannot be signed again', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup));
    $number = RegistrationCard::query()->sole()->number;

    $this->post(signUrl($setup), cardPayload($setup, ['full_name' => 'Changed Name']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect(RegistrationCard::query()->count())->toBe(1)
        ->and(RegistrationCard::query()->sole()->number)->toBe($number)
        ->and($setup['guest']->refresh()->full_name)->toBe('Aisyah Rahman');
});

test('signing is refused unless every checklist item is ticked', function () {
    $setup = cardSetup();
    $ticks = cardTicks($setup['property'], Locale::Malay);

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['ticks' => array_slice($ticks, 1)]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->post(signUrl($setup), cardPayload($setup, ['ticks' => []]))->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $card = RegistrationCard::query()->sole();

    expect($card->status)->toBe(RegistrationCardStatus::Draft)
        ->and($card->number)->toBeNull()
        ->and($setup['guest']->refresh()->preferred_locale)->toBeNull()
        ->and(Activity::query()->where('event', 'registration_card.signed')->count())->toBe(0);
});

test('ticks for a version with no checklist items are not needed', function () {
    $setup = cardSetup();
    $document = $setup['property']->termsDocuments()->ofKind(TermsDocumentKind::RegistrationTerms)->sole();
    $document->versions()->create(['locale' => 'en', 'version' => 2, 'body' => 'No boxes here.', 'published_at' => now()]);

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['locale' => 'en', 'ticks' => []]))
        ->assertRedirect(route('registration.done', [$setup['property']->code, $setup['unitGuest']]));
});

test('a signature that is not a PNG is refused', function () {
    $setup = cardSetup();

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['signature' => 'data:image/png;base64,'.base64_encode('not an image')]))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->post(signUrl($setup), cardPayload($setup, ['signature' => 'data:text/html;base64,PGI+']))->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect(RegistrationCard::query()->sole()->status)->toBe(RegistrationCardStatus::Draft);
});

test('a language with no published terms is refused', function () {
    $setup = cardSetup();
    $payload = cardPayload($setup, ['locale' => 'ms']);
    $setup['property']->termsDocuments()->ofKind(TermsDocumentKind::RegistrationTerms)->sole()->versions()->forLocale(Locale::Malay)->delete();

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), $payload)
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
});

test('required fields follow the card layout', function () {
    $setup = cardSetup();
    $setup['property']->registrationCardFields()->where('field', 'email')->update(['visibility' => 'required']);
    $setup['property']->registrationCardFields()->where('field', 'phone')->update(['visibility' => 'hidden']);

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['phone' => 'not a phone']))
        ->assertSessionHasErrors('email')
        ->assertSessionDoesntHaveErrors('phone');

    expect(RegistrationCard::query()->where('status', RegistrationCardStatus::Signed)->exists())->toBeFalse();
});

test('a missing ID document is refused when the field is Required, and an existing one can be reused', function () {
    $setup = cardSetup();
    $document = GuestIdentityDocument::factory()->create(['guest_id' => $setup['guest']->id]);

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['identity' => null]))
        ->assertSessionHasErrors('identity_document_id');
    $this->post(signUrl($setup), cardPayload($setup, ['identity' => null, 'identity_document_id' => $document->id, 'vehicle_plate' => 'WXY 1234']))->assertSessionHasNoErrors();

    expect(RegistrationCard::query()->sole()->identity_document_id)->toBe($document->id);
});

test('another guest\'s ID document cannot be used', function () {
    $setup = cardSetup();
    $foreign = GuestIdentityDocument::factory()->create();

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['identity' => null, 'identity_document_id' => $foreign->id]))
        ->assertSessionHasErrors('identity_document_id');
});

test('voiding a signed card keeps its record and lets a new card be signed', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup));
    $first = RegistrationCard::query()->sole();

    $this->post(route('registration.void', [$setup['property']->code, $setup['unitGuest']]), ['reason' => 'Wrong name'])
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    $first->refresh();
    expect($first->status)->toBe(RegistrationCardStatus::Void)
        ->and($first->void_reason)->toBe('Wrong name')
        ->and($first->snapshot)->not->toBeNull()
        ->and(Activity::query()->where('event', 'registration_card.voided')->count())->toBe(1);

    $this->post(signUrl($setup), cardPayload($setup))->assertSessionHas('inertia.flash_data.toast.type', 'success');

    expect(RegistrationCard::query()->count())->toBe(2)
        ->and(RegistrationCard::query()->where('status', 'signed')->count())->toBe(1);
});

test('voiding needs a reason and a card that is not void', function () {
    $setup = cardSetup();
    $url = route('registration.void', [$setup['property']->code, $setup['unitGuest']]);

    $this->actingAs($setup['owner'])->post($url, ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post($url, ['reason' => 'No card yet'])->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $card = app(PrepareRegistrationCard::class)($setup['unitGuest']);

    expect(app(VoidRegistrationCard::class)($setup['owner'], $card, 'Reason'))->toBeTrue()
        ->and(app(VoidRegistrationCard::class)($setup['owner'], $card, 'Again'))->toBeFalse()
        ->and(RegistrationCardStatus::Void->canTransitionTo(RegistrationCardStatus::Draft))->toBeFalse();
});

test('front desk can sign but not void, and finance can do neither', function () {
    $frontDesk = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create();
    $setup = cardSetup($frontDesk);

    $this->actingAs($frontDesk);
    expect(cardSheet($setup)['card']['canVoid'])->toBeFalse();
    $this->post(route('registration.void', [$setup['property']->code, $setup['unitGuest']]), ['reason' => 'x'])->assertForbidden();

    $finance = User::factory()->withRole(DefaultRoleEnum::Finance)->create();
    $this->actingAs($finance)->get(route('registration.show', [$finance->property->code, $setup['unitGuest']]))->assertForbidden();
});

test('only one open card exists for a unit guest', function () {
    $setup = cardSetup();
    app(PrepareRegistrationCard::class)($setup['unitGuest']);

    expect(fn () => DB::transaction(fn () => RegistrationCard::factory()->create(['unit_guest_id' => $setup['unitGuest']->id])))->toThrow(UniqueConstraintViolationException::class)
        ->and(app(PrepareRegistrationCard::class)($setup['unitGuest'])->id)->toBe(RegistrationCard::query()->sole()->id);
});

test('the requirement follows the card scope and leaves out signed guests and minors', function () {
    $setup = cardSetup();
    $adult = UnitGuest::factory()->for($setup['unit'])->create();
    $adult->guest->update(['date_of_birth' => '1990-01-01']);
    $child = UnitGuest::factory()->for($setup['unit'])->create();
    $child->guest->update(['date_of_birth' => '2020-01-01']);
    $requirement = app(RegistrationCardRequirement::class);

    expect($requirement->missingFor($setup['unit'], $setup['property'])->pluck('id')->all())->toBe([$setup['unitGuest']->id]);

    $setup['property']->settings->update(['registration_card_scope' => RegistrationCardScope::EveryAdult]);
    $property = $setup['property']->refresh();

    expect($requirement->missingFor($setup['unit'], $property)->pluck('id')->sort()->values()->all())->toBe([$setup['unitGuest']->id, $adult->id]);

    RegistrationCard::factory()->create([
        'unit_guest_id' => $adult->id,
        'status' => 'signed',
        'signed_at' => now(),
        'terms_id' => $property->termsDocuments()->ofKind(TermsDocumentKind::RegistrationTerms)->sole()->versions()->value('id'),
        'snapshot' => [],
        'number' => 'RC-TEST-1',
    ]);

    expect($requirement->missingFor($setup['unit'], $property)->pluck('id')->all())->toBe([$setup['unitGuest']->id]);
});

test('the stay lines come from the unit', function () {
    $setup = cardSetup();
    $values = app(RegistrationCardStay::class)->valuesFor($setup['unitGuest'], $setup['property']);

    expect($values['booking_number'])->toBe($setup['unit']->reservation->reference)
        ->and($values['check_in'])->toBe('02 Nov 2026, 15:00')
        ->and($values['check_out'])->toBe('05 Nov 2026, 11:00')
        ->and($values['nights'])->toBe('3')
        ->and($values['guest_count'])->toBe('Adults 2')
        ->and($values['room'])->toBe($setup['unit']->roomType->name)
        ->and($values['rate_per_night'])->toBe('MYR 100.00')
        ->and($values['total_charges'])->toBe('MYR 300.00');
});

test('the labels come in the chosen language and fall back to English', function () {
    $labels = app(RegistrationCardLabels::class);

    expect($labels->for(Locale::Malay)['Full name'])->toBe('Nama penuh')
        ->and($labels->for(Locale::English)['Full name'])->toBe('Full name')
        ->and($labels->for(Locale::Malay)['Please fill in.'])->toBe('Sila isi.');
});

test('the Guests tab links to the card only for staff who may sign', function () {
    $setup = cardSetup();

    $this->actingAs($setup['owner'])
        ->get(route('reservations.guests', [$setup['property']->code, $setup['unit']->reservation_id]))
        ->assertInertia(fn (Assert $page) => $page->where('guests.1.cardUnitGuestId', $setup['unitGuest']->id));

    $viewer = User::factory()->withRole(DefaultRoleEnum::Finance)->create();
    $other = cardSetup($viewer);

    $this->actingAs($viewer)
        ->get(route('reservations.guests', [$other['property']->code, $other['unit']->reservation_id]))
        ->assertInertia(fn (Assert $page) => $page->where('guests.1.cardUnitGuestId', null));
});

test('every action refuses a card that is not a draft, without writing', function () {
    $setup = cardSetup();
    $card = app(PrepareRegistrationCard::class)($setup['unitGuest']);
    $card->forceFill(['status' => RegistrationCardStatus::Void])->save();

    $signed = app(SignRegistrationCard::class)($setup['owner'], $card, new SignRegistrationCardData(
        profile: ['full_name' => 'X'],
        identity: null,
        identityDocumentId: null,
        vehiclePlate: null,
        remarks: null,
        marketingConsent: false,
        locale: Locale::English,
        ticks: cardTicks($setup['property']),
        signature: CARD_SIGNATURE,
        signerName: 'X',
    ));

    $saved = app(SaveRegistrationCardDraft::class)($setup['owner'], $card, new RegistrationCardDraftData(identity: null, identityDocumentId: null, vehiclePlate: 'WXY 1', remarks: null));

    expect($signed)->toBeFalse()
        ->and($saved)->toBeFalse()
        ->and($setup['guest']->refresh()->full_name)->not->toBe('X')
        ->and($card->refresh()->vehicle_plate)->toBeNull();
});

test('the guest screen shows the card to sign', function () {
    $setup = cardSetup();

    $this->actingAs($setup['owner'])
        ->get(route('registration.guest', [$setup['property']->code, $setup['unitGuest'], 'locale' => 'ms']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('registration/guest')
            ->where('card.locale', 'ms')
            ->where('card.walkPosition', 1)
            ->where('card.walkTotal', 1)
            ->where('card.labels.Agree to all', 'Setuju semua'));
});

test('staff save the ID document and the vehicle plate on a draft, and the guest screen keeps them', function () {
    $setup = cardSetup();
    $setup['property']->registrationCardFields()->where('field', 'vehicle_plate')->update(['visibility' => 'optional']);
    $url = route('registration.update', [$setup['property']->code, $setup['unitGuest']]);

    $this->actingAs($setup['owner'])
        ->put($url, ['identity' => ['type' => 'mykad', 'number' => '900101-14-1234'], 'vehicle_plate' => 'WXY 1234'])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('inertia.flash_data.toast');

    $card = RegistrationCard::query()->sole();
    $document = $setup['guest']->documents()->sole();

    expect($card->identity_document_id)->toBe($document->id)
        ->and($card->vehicle_plate)->toBe('WXY 1234');

    $this->get(route('registration.guest', [$setup['property']->code, $setup['unitGuest']]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('card.cardDocumentId', $document->id)
            ->where('card.values.vehicle_plate', 'WXY 1234'));

    $this->post(signUrl($setup), cardPayload($setup, ['identity' => null, 'identity_document_id' => $document->id, 'vehicle_plate' => 'WXY 1234']))
        ->assertSessionHasNoErrors();

    expect($card->refresh()->status)->toBe(RegistrationCardStatus::Signed)
        ->and($card->identity_document_id)->toBe($document->id)
        ->and($setup['guest']->documents()->count())->toBe(1);

    $this->put($url, ['vehicle_plate' => 'Changed'])->assertSessionHasErrors('form');

    expect($card->refresh()->vehicle_plate)->toBe('WXY 1234');
});

test('remarks sit after the vehicle plate, are optional by default and are saved by staff on a draft', function () {
    $setup = cardSetup();
    $fields = $setup['property']->registrationCardFields()->ordered()->pluck('field')->map->value->all();
    $url = route('registration.update', [$setup['property']->code, $setup['unitGuest']]);

    expect($fields[array_search('vehicle_plate', $fields, true) + 1])->toBe('remarks')
        ->and($setup['property']->registrationCardFields()->where('field', 'remarks')->sole()->visibility->value)->toBe('optional');

    $this->actingAs($setup['owner'])->put($url, ['remarks' => 'Late arrival'])->assertSessionHasNoErrors();

    expect(RegistrationCard::query()->sole()->remarks)->toBe('Late arrival');

    $this->put($url, ['remarks' => str_repeat('a', 501)])->assertSessionHasErrors('remarks');

    expect(RegistrationCard::query()->sole()->remarks)->toBe('Late arrival');
});

test('signing follows the Layout for remarks and freezes them in the snapshot and the PDF', function () {
    $setup = cardSetup();
    $field = $setup['property']->registrationCardFields()->where('field', 'remarks');

    $field->update(['visibility' => 'required']);
    $this->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup))->assertSessionHasErrors('remarks');
    $this->post(signUrl($setup), cardPayload($setup, ['remarks' => str_repeat('a', 501)]))->assertSessionHasErrors('remarks');

    $field->update(['visibility' => 'hidden']);
    $this->post(signUrl($setup), cardPayload($setup, ['remarks' => 'Ignored']))->assertSessionHasNoErrors();

    expect(RegistrationCard::query()->sole()->remarks)->toBeNull();
});

test('signed remarks are frozen and printed on the card', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup, ['remarks' => 'Extra pillow']))->assertSessionHasNoErrors();

    $card = RegistrationCard::query()->sole();
    $document = app(RegistrationCardDocumentBuilder::class)->forSigned($card);
    $card->forceFill(['remarks' => 'Changed later'])->save();

    expect(collect($card->snapshot['fields'])->firstWhere('field', 'remarks')['value'])->toBe('Extra pillow')
        ->and(collect($document->fields)->firstWhere('field', 'remarks')['value'])->toBe('Extra pillow')
        ->and(cardHtml($setup['property'], $document))->toContain('Extra pillow');
});

test('the PDF draws each checklist box where the terms put it, and remarks sit before the signature', function () {
    $setup = cardSetup();
    $card = signedCard($setup, ['remarks' => 'Extra pillow']);
    $document = app(RegistrationCardDocumentBuilder::class)->forSigned($card);
    app()->setLocale('ms');
    $html = cardHtml($setup['property'], $document);

    expect($document->termsParts)->not->toBeEmpty()
        ->and(collect($document->termsParts)->sum(fn (array $part): int => count($part['items'])))->toBe(count($document->items))
        ->and(collect($document->termsParts)->flatMap(fn (array $part) => $part['items'])->every(fn (array $item): bool => $item['ticked']))->toBeTrue()
        ->and(strpos($html, 'Extra pillow'))->toBeGreaterThan(strpos($html, 'Terma'))
        ->and(strpos($html, 'Extra pillow'))->toBeLessThan(strpos($html, 'Tandatangan tetamu'));
});

test('a card signed before the terms parts were kept still prints its checklist', function () {
    $setup = cardSetup();
    $card = signedCard($setup);
    $snapshot = $card->snapshot;
    unset($snapshot['terms']['parts']);
    $card->forceFill(['snapshot' => $snapshot])->save();

    $document = app(RegistrationCardDocumentBuilder::class)->forSigned($card->refresh());

    expect($document->termsParts)->toBeNull()
        ->and(cardHtml($setup['property'], $document))->toContain($document->items[0]['text']);
});

test('a blank form shows an empty remarks box', function () {
    $setup = cardSetup();
    $card = app(PrepareRegistrationCard::class)($setup['unitGuest']);

    $document = app(RegistrationCardDocumentBuilder::class)->forBlank($setup['property'], $card, Locale::English);

    expect(collect($document->fields)->firstWhere('field', 'remarks')['value'])->toBe('')
        ->and(cardHtml($setup['property'], $document))->toContain('remarks-empty');
});

test('the draft cannot use another guest\'s ID document', function () {
    $setup = cardSetup();
    $stranger = GuestIdentityDocument::factory()->create();

    $this->actingAs($setup['owner'])
        ->put(route('registration.update', [$setup['property']->code, $setup['unitGuest']]), ['identity_document_id' => $stranger->id])
        ->assertSessionHasErrors('identity_document_id');
});

test('after signing, the thank-you screen names the next guest of the unit until none is left', function () {
    $setup = cardSetup();
    $setup['property']->settings->update(['registration_card_scope' => RegistrationCardScope::EveryAdult]);
    $second = UnitGuest::factory()->for($setup['unit'])->create();
    $done = route('registration.done', [$setup['property']->code, $setup['unitGuest']]);

    $this->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup))->assertRedirect($done);

    $this->get($done)->assertInertia(fn (Assert $page) => $page
        ->component('registration/done')
        ->where('done.nextUnitGuestId', $second->id)
        ->where('done.nextGuestName', $second->guest->full_name)
        ->where('done.nextPosition', 2)
        ->where('done.total', 2)
        ->where('done.locale', 'ms')
        ->where('done.labels.Continue', 'Teruskan'));

    $this->get(route('registration.guest', [$setup['property']->code, $setup['unitGuest']]))->assertRedirect($done);

    $this->post(route('registration.sign', [$setup['property']->code, $second]), cardPayload($setup, ['full_name' => 'Ali Hassan', 'signer_name' => 'Ali Hassan']))
        ->assertRedirect(route('registration.done', [$setup['property']->code, $second]));

    $this->get(route('registration.done', [$setup['property']->code, $second]))
        ->assertInertia(fn (Assert $page) => $page->where('done.nextUnitGuestId', null));
});

test('a refused signature goes back to the guest screen in the same language', function () {
    $setup = cardSetup();

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['ticks' => []]))
        ->assertRedirect(route('registration.guest', [$setup['property']->code, $setup['unitGuest'], 'locale' => 'ms']))
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
});

function signedCard(array $setup, array $changes = []): RegistrationCard
{
    test()->actingAs($setup['owner'])->post(signUrl($setup), cardPayload($setup, $changes))->assertSessionHasNoErrors();

    return RegistrationCard::query()->sole()->refresh();
}

test('the sheet of a signed card sends the checklist items ticked at signing', function () {
    $setup = cardSetup();
    $card = signedCard($setup);
    $ticked = array_column($card->snapshot['terms']['items'], 'position');

    $sheet = cardSheet($setup);

    expect($ticked)->not->toBeEmpty()
        ->and($sheet['card']['signedTicks'])->toBe($ticked)
        ->and($sheet['card']['draftFields'])->toBeNull()
        ->and($sheet['card']['signedFields'][0]['field'])->toBe('full_name');
});

test('the signed card downloads as a PDF that is rendered once and kept', function () {
    $setup = cardSetup();
    $card = signedCard($setup);
    $url = route('registration.pdf', [$setup['property']->code, $setup['unitGuest']]);

    $response = $this->get($url)->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($card->getMedia(RegistrationCard::PDF))->toHaveCount(1);

    $firstId = $card->getFirstMedia(RegistrationCard::PDF)->id;
    $this->get($url)->assertOk();

    expect($card->refresh()->getMedia(RegistrationCard::PDF))->toHaveCount(1)
        ->and($card->getFirstMedia(RegistrationCard::PDF)->id)->toBe($firstId)
        ->and(file_get_contents($card->getFirstMedia(RegistrationCard::PDF)->getPath()))->toStartWith('%PDF');
});

test('a draft card has no PDF to download', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner']);
    app(PrepareRegistrationCard::class)($setup['unitGuest']);

    $this->get(route('registration.pdf', [$setup['property']->code, $setup['unitGuest']]))
        ->assertRedirect(route('registration.show', [$setup['property']->code, $setup['unitGuest']]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => __('There is no signed card to download.')]);

    expect(RegistrationCard::query()->first()->getMedia(RegistrationCard::PDF))->toHaveCount(0);
});

test('the blank form prints from a draft in the chosen language and is refused once signed', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner']);

    $response = $this->get(route('registration.blank', [$setup['property']->code, $setup['unitGuest'], 'locale' => 'ms']))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')
        ->and($response->getContent())->toStartWith('%PDF')
        ->and(RegistrationCard::query()->sole()->getMedia(RegistrationCard::PDF))->toHaveCount(0);

    signedCard($setup);

    $this->get(route('registration.blank', [$setup['property']->code, $setup['unitGuest']]))
        ->assertRedirect(route('registration.show', [$setup['property']->code, $setup['unitGuest']]));
});

test('the PDF routes need the sign permission and the right property', function () {
    $setup = cardSetup();
    $other = cardSetup();
    $housekeeping = User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create();

    $this->actingAs($setup['owner'])->get(route('registration.pdf', [$setup['property']->code, $other['unitGuest']]))->assertNotFound();
    $this->get(route('registration.blank', [$setup['property']->code, $other['unitGuest']]))->assertNotFound();
    $this->actingAs($housekeeping)->get(route('registration.pdf', [$housekeeping->property->code, $setup['unitGuest']]))->assertForbidden();
    $this->get(route('registration.blank', [$housekeeping->property->code, $setup['unitGuest']]))->assertForbidden();
});

test('a signed document is built from the snapshot in the signed language', function () {
    $setup = cardSetup();
    $card = signedCard($setup);
    $setup['guest']->forceFill(['full_name' => 'Changed Later'])->save();

    $document = app(RegistrationCardDocumentBuilder::class)->forSigned($card);
    app()->setLocale('ms');
    $html = cardHtml($setup['property'], $document);

    expect($document->locale)->toBe(Locale::Malay)
        ->and($document->number)->toBe($card->number)
        ->and($document->fields[0])->toBe(['field' => 'full_name', 'section' => 'guest', 'label' => 'Nama penuh', 'value' => 'Aisyah Rahman'])
        ->and(collect($document->fields)->firstWhere('label', 'Kewarganegaraan')['value'])->toBe('Malaysia')
        ->and(array_column($document->items, 'ticked'))->each->toBeTrue()
        ->and($document->signatureDataUri)->toStartWith('data:image/png;base64,')
        ->and($html)->toContain('Kad pendaftaran', 'Maklumat tetamu', 'Aisyah Rahman', 'Tandatangan tetamu')
        ->and($html)->not->toContain('Changed Later');
});

test('a blank document has every visible field, empty boxes and no signature', function () {
    $setup = cardSetup();
    $card = app(PrepareRegistrationCard::class)($setup['unitGuest']);

    $document = app(RegistrationCardDocumentBuilder::class)->forBlank($setup['property'], $card, Locale::Malay);

    expect($document->locale)->toBe(Locale::Malay)
        ->and($document->signatureDataUri)->toBeNull()
        ->and($document->signedAt)->toBeNull()
        ->and($document->fields)->not->toBeEmpty()
        ->and(array_column($document->items, 'ticked'))->each->toBeFalse()
        ->and(collect($document->fields)->contains('value', ''))->toBeTrue()
        ->and(collect($document->fields)->pluck('label'))->not->toContain('Persetujuan pemasaran');
});

test('a document with Chinese text prints in the print design font', function () {
    $setup = cardSetup();
    $document = new RegistrationCardDocument(Locale::English, 'Hotel', 'RC-1', [['field' => 'full_name', 'section' => 'guest', 'label' => 'Name', 'value' => '王小明']], '<p>入住须知 ✓</p>', [['text' => '我同意', 'ticked' => true]], null, null, null);

    $pdf = app(RegistrationCardPdf::class)->render($setup['property'], $document);

    expect($pdf)->toStartWith('%PDF')->toContain('Arimo')->toContain('NotoSansSC');
});

test('the card prints with the print design of the property', function () {
    $setup = cardSetup();
    $setup['property']->printSetting->update(['font' => 'fancy', 'font_size' => 'large', 'footer_text' => 'Thank you for staying']);
    $document = app(RegistrationCardDocumentBuilder::class)->forSigned(signedCard($setup));

    expect(cardHtml($setup['property'], $document))
        ->toContain("font-family: 'Lora'")
        ->toContain('font-size: 10.5pt')
        ->toContain('Thank you for staying');
});

test('the header of the card is one line or the full letterhead', function (RegistrationCardHeader $header, bool $printsAddress) {
    $setup = cardSetup();
    $setup['property']->update(['address_line1' => 'Lot 12, Jalan Pantai']);
    $setup['property']->settings->update(['registration_card_header' => $header]);
    $document = app(RegistrationCardDocumentBuilder::class)->forSigned(signedCard($setup));
    $html = cardHtml($setup['property'], $document);

    expect(str_contains($html, 'Lot 12, Jalan Pantai'))->toBe($printsAddress)
        ->and($html)->toContain($document->number);
})->with([
    'compact' => [RegistrationCardHeader::Compact, false],
    'normal' => [RegistrationCardHeader::Normal, true],
]);

test('a signed card keeps the property name it was signed with in the header', function () {
    $setup = cardSetup();
    $card = signedCard($setup);
    $old = $setup['property']->name;
    $setup['property']->update(['name' => 'Renamed Hotel']);

    expect(cardHtml($setup['property'], app(RegistrationCardDocumentBuilder::class)->forSigned($card)))
        ->toContain(e($old))
        ->not->toContain('Renamed Hotel');
});

test('a source that hides prices leaves them off the card, the blank form and the signed copy', function (bool $hides) {
    $setup = cardSetup();
    $setup['property']->registrationCardFields()->whereIn('field', ['rate_per_night', 'total_charges'])->update(['visibility' => 'required']);
    $setup['unit']->reservation->bookingSource->update(['hides_card_prices' => $hides]);
    $prices = fn (array $fields): array => array_values(array_intersect(array_column($fields, 'field'), ['rate_per_night', 'total_charges']));
    $this->actingAs($setup['owner']);

    $sheet = cardSheet($setup)['card'];
    $blank = app(RegistrationCardDocumentBuilder::class)->forBlank($setup['property'], RegistrationCard::query()->sole(), Locale::English);
    $signed = signedCard($setup);

    $expected = $hides ? [] : ['rate_per_night', 'total_charges'];
    expect($prices($sheet['fields']))->toBe($expected)
        ->and($prices($sheet['draftFields']))->toBe($expected)
        ->and($prices($blank->fields))->toBe($expected)
        ->and($prices($signed->snapshot['fields']))->toBe($expected)
        ->and(array_column($blank->fields, 'field'))->toContain('booking_number', 'room');
})->with(['hidden' => true, 'shown' => false]);

test('a draft follows the booking to its new source, and a signed card keeps its prices', function () {
    $setup = cardSetup();
    $setup['property']->registrationCardFields()->where('field', 'total_charges')->update(['visibility' => 'required']);
    $hiding = BookingSource::factory()->for($setup['property'])->create(['hides_card_prices' => true]);
    $draft = app(PrepareRegistrationCard::class)($setup['unitGuest']);
    $builder = app(RegistrationCardDocumentBuilder::class);

    $setup['unit']->reservation->forceFill(['booking_source_id' => $hiding->id])->save();
    expect(array_column($builder->forBlank($setup['property'], $draft, Locale::English)->fields, 'field'))->not->toContain('total_charges');

    $hiding->update(['hides_card_prices' => false]);
    $this->actingAs($setup['owner']);
    $signed = signedCard($setup);
    $hiding->update(['hides_card_prices' => true]);
    expect(array_column($builder->forSigned($signed)->fields, 'field'))->toContain('total_charges');
});

test('the staff choice for one card wins over the source, up to the signed copy', function (bool $sourceHides, bool $choice) {
    $setup = cardSetup();
    $setup['property']->registrationCardFields()->where('field', 'total_charges')->update(['visibility' => 'required']);
    $setup['unit']->reservation->bookingSource->update(['hides_card_prices' => $sourceHides]);
    $this->actingAs($setup['owner'])
        ->put(route('registration.update', [$setup['property']->code, $setup['unitGuest']]), ['show_prices' => $choice])
        ->assertSessionHasNoErrors();

    $sheet = cardSheet($setup);
    $guestFields = $this->get(route('registration.guest', [$setup['property']->code, $setup['unitGuest']]))->inertiaProps('card.fields');
    $blank = app(RegistrationCardDocumentBuilder::class)->forBlank($setup['property'], RegistrationCard::query()->sole(), Locale::English);
    $signed = signedCard($setup);

    expect($sheet['prices'])->toMatchArray(['choice' => $choice, 'sourceShows' => ! $sourceHides])
        ->and(in_array('total_charges', array_column($guestFields, 'field'), true))->toBe($choice)
        ->and(in_array('total_charges', array_column($blank->fields, 'field'), true))->toBe($choice)
        ->and(in_array('total_charges', array_column($signed->snapshot['fields'], 'field'), true))->toBe($choice);
})->with([
    'shown although the source hides' => [true, true],
    'hidden although the source shows' => [false, false],
]);

test('the sheet offers only the prices the Layout shows, and a signed card has no switch', function () {
    $setup = cardSetup();
    $this->actingAs($setup['owner'])
        ->put(route('registration.update', [$setup['property']->code, $setup['unitGuest']]), ['show_prices' => true]);

    expect(cardSheet($setup)['prices']['lines'])->toBe([])
        ->and(array_column(cardSheet($setup)['card']['fields'], 'field'))->not->toContain('total_charges', 'rate_per_night');

    $setup['property']->registrationCardFields()->where('field', 'total_charges')->update(['visibility' => 'required']);
    expect(cardSheet($setup)['prices']['lines'])->toBe([['field' => 'total_charges', 'label' => 'Total charges', 'value' => 'MYR 300.00']]);

    signedCard($setup);
    expect(cardSheet($setup)['prices'])->toBeNull();
});

test('a new card after a void follows the source again', function () {
    $setup = cardSetup();
    $card = app(PrepareRegistrationCard::class)($setup['unitGuest']);
    $card->forceFill(['show_prices' => true])->save();
    app(VoidRegistrationCard::class)($setup['owner'], $card, 'Wrong guest');

    expect(app(PrepareRegistrationCard::class)($setup['unitGuest'])->refresh()->show_prices)->toBeNull();
});

test('a draft save without a price choice keeps the one on the card', function () {
    $setup = cardSetup();
    $url = route('registration.update', [$setup['property']->code, $setup['unitGuest']]);
    $this->actingAs($setup['owner'])->put($url, ['show_prices' => false])->assertSessionHasNoErrors();

    $this->put($url, ['remarks' => 'Late arrival', 'show_prices' => null])->assertSessionHasNoErrors();

    expect(RegistrationCard::query()->sole())
        ->remarks->toBe('Late arrival')
        ->show_prices->toBeFalse();
});

test('signing is refused when the prices are not the ones the guest saw', function (bool $showsNow, array $seen) {
    $setup = cardSetup();
    $setup['property']->registrationCardFields()->where('field', 'total_charges')->update(['visibility' => 'required']);
    $card = app(PrepareRegistrationCard::class)($setup['unitGuest']);
    $card->forceFill(['show_prices' => $showsNow])->save();

    $this->actingAs($setup['owner'])
        ->post(signUrl($setup), cardPayload($setup, ['seen_prices' => $seen]))
        ->assertRedirect(route('registration.guest', [$setup['property']->code, $setup['unitGuest'], 'locale' => 'ms']))
        ->assertSessionHas('inertia.flash_data.toast.message', 'The prices on this card have changed. Check them, then sign again.');

    expect($card->refresh()->status)->toBe(RegistrationCardStatus::Draft)
        ->and($card->number)->toBeNull()
        ->and($setup['guest']->refresh()->full_name)->not->toBe('Aisyah Rahman')
        ->and(Activity::query()->where('event', 'registration_card.signed')->count())->toBe(0);
})->with([
    'prices were hidden, now shown' => [true, []],
    'prices were shown, now hidden' => [false, ['total_charges' => 'MYR 300.00']],
    'the amount changed' => [true, ['total_charges' => 'MYR 250.00']],
]);

test('signing works with the prices the guest saw', function (bool $shows, array $seen) {
    $setup = cardSetup();
    $setup['property']->registrationCardFields()->whereIn('field', ['rate_per_night', 'total_charges'])->update(['visibility' => 'required']);
    app(PrepareRegistrationCard::class)($setup['unitGuest'])->forceFill(['show_prices' => $shows])->save();

    expect(signedCard($setup, ['seen_prices' => $seen])->status)->toBe(RegistrationCardStatus::Signed);
})->with([
    'shown, in any order' => [true, ['total_charges' => 'MYR 300.00', 'rate_per_night' => 'MYR 100.00']],
    'hidden' => [false, []],
]);
