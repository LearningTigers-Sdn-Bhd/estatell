<?php

use App\Actions\Property\SeedPropertyDefaults;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Actions\Reservations\SeedConfirmationLetter;
use App\Enums\Locale;
use App\Enums\PermissionEnum;
use App\Enums\PropertyType;
use App\Enums\TermsDocumentKind;
use App\Enums\TermsPlaceholder;
use App\Enums\TermsPreset;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RoomType;
use App\Models\TermsDocument;
use App\Models\User;
use App\Services\Registration\TermsRenderer;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/** @return array{0: User, 1: Property, 2: TermsDocument} */
function letterProperty(PropertyType $type = PropertyType::Resort): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    $property->update(['type' => $type]);
    PropertySetting::factory()->for($property)->create();
    app(SeedRegistrationTerms::class)($property, $type);
    app(SeedConfirmationLetter::class)($property, $type);

    return [$owner, $property, $property->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter)->where('is_default', true)->firstOrFail()];
}

function letterUrl(Property $property, string $name = 'settings.confirmation-letter.letters', array $parameters = []): string
{
    return route($name, [$property->code, ...$parameters]);
}

test('every letter preset ships in both languages with a version, one booking details line, no tick boxes and only letter placeholders', function (TermsPreset $preset, Locale $locale) {
    $renderer = app(TermsRenderer::class);
    $kind = TermsDocumentKind::ConfirmationLetter;
    $body = $preset->body($locale, kind: $kind);

    expect($preset->version($locale, $kind))->toBeGreaterThanOrEqual(1)
        ->and($body)->toContain(TermsPlaceholder::BookingDetails->token())
        ->and($renderer->placesBookingDetailsOnce($body))->toBeTrue()
        ->and($renderer->items($body))->toBe([])
        ->and($renderer->unknownPlaceholders($body, $kind))->toBe([])
        ->and($body)->not->toContain('version:');
})->with(fn () => collect(TermsPreset::cases())->crossJoin(Locale::cases())->all());

test('letter placeholders are refused in terms, and terms placeholders work in letters', function () {
    $renderer = app(TermsRenderer::class);

    expect($renderer->unknownPlaceholders('{{guest_name}} {{booking_details}}', TermsDocumentKind::RegistrationTerms))->toBe(['guest_name', 'booking_details'])
        ->and($renderer->unknownPlaceholders('{{property_name}} {{check_in_time}} {{guest_name}}', TermsDocumentKind::ConfirmationLetter))->toBe([]);
});

test('property defaults seed one default letter from the type template, and seeding again changes nothing', function () {
    $property = Property::factory()->create(['country_code' => 'MY']);

    app(SeedPropertyDefaults::class)($property, PropertyType::Resort, 'MY');
    app(SeedConfirmationLetter::class)($property, PropertyType::Resort);

    $letter = $property->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter)->sole();
    $versions = $letter->versions()->orderBy('locale')->get();

    expect($letter->name)->toBe('Standard')
        ->and($letter->is_default)->toBeTrue()
        ->and($versions->pluck('locale')->all())->toBe([Locale::English, Locale::Malay])
        ->and($versions->pluck('version')->unique()->all())->toBe([1])
        ->and($versions->pluck('preset')->unique()->all())->toBe([TermsPreset::Resort])
        ->and($versions->first()->body)->toBe(TermsPreset::Resort->body(Locale::English, kind: TermsDocumentKind::ConfirmationLetter))
        ->and($property->termsDocuments()->ofKind(TermsDocumentKind::RegistrationTerms)->count())->toBe(1);
});

test('the letters tab lists letters only, and a terms document is not found on its routes', function () {
    [$owner, $property, $letter] = letterProperty();
    $terms = $property->termsDocuments()->ofKind(TermsDocumentKind::RegistrationTerms)->sole();

    $this->actingAs($owner)
        ->get(letterUrl($property))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/confirmation-letter/letters')
            ->has('documents', 1)
            ->where('documents.0.id', $letter->id)
            ->where('documents.0.kind', 'confirmation_letter'));

    $this->get(letterUrl($property, 'settings.confirmation-letter.letters.documents.edit', [$terms->id]))->assertNotFound();
    $this->post(letterUrl($property, 'settings.confirmation-letter.letters.versions.store', [$terms->id]), ['locale' => 'en', 'body' => 'x'])->assertNotFound();
    $this->delete(letterUrl($property, 'settings.confirmation-letter.letters.documents.destroy', [$terms->id]))->assertNotFound();
});

test('the letter editor previews sample booking details', function () {
    [$owner, $property, $letter] = letterProperty();

    $this->actingAs($owner)
        ->get(letterUrl($property, 'settings.confirmation-letter.letters.documents.edit', [$letter->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/confirmation-letter/letters/edit')
            ->where('document.kind', 'confirmation_letter')
            ->where('editor.kind', 'confirmation_letter')
            ->where('editor.placeholderValues.guest_name', 'Tan Wei Ming')
            ->where('editor.placeholderValues.property_name', $property->name));
});

test('the letters need settings.manage, not the terms permission', function () {
    [, $property] = letterProperty();
    $termsManager = User::factory()->for($property)->withPermissions([PermissionEnum::RegistrationCardManageTerms])->create();

    $this->actingAs($termsManager)->get(letterUrl($property))->assertForbidden();
    $this->post(letterUrl($property, 'settings.confirmation-letter.letters.documents.store'), ['name' => 'Long stay', 'preset' => 'resort'])->assertForbidden();
});

test('a new letter starts from the letter template, and its name is unique among letters only', function () {
    [$owner, $property] = letterProperty();
    $url = letterUrl($property, 'settings.confirmation-letter.letters.documents.store');

    $this->actingAs($owner)->post($url, ['name' => 'standard', 'preset' => 'hostel'])->assertSessionHasErrors('name');
    $this->post($url, ['name' => 'Dorm guests', 'preset' => 'hostel'])->assertSessionHasNoErrors();

    $letter = $property->termsDocuments()->where('name', 'Dorm guests')->sole();

    expect($letter->kind)->toBe(TermsDocumentKind::ConfirmationLetter)
        ->and($letter->is_default)->toBeFalse()
        ->and($letter->versions()->forLocale(Locale::English)->sole()->body)->toBe(TermsPreset::Hostel->body(Locale::English, kind: TermsDocumentKind::ConfirmationLetter));

    $this->post(letterUrl($property, 'settings.registration-card.terms.documents.store'), ['name' => 'Dorm guests', 'preset' => 'hostel'])->assertSessionHasNoErrors();
});

test('publishing a letter refuses tick boxes and a misplaced booking details line, and logs the letter kind', function () {
    [$owner, $property, $letter] = letterProperty();
    $url = letterUrl($property, 'settings.confirmation-letter.letters.versions.store', [$letter->id]);

    $this->actingAs($owner)->post($url, ['locale' => 'en', 'body' => "Dear {{guest_name}},\n\n- [ ] I agree."])->assertSessionHasErrors('body');
    $this->post($url, ['locale' => 'en', 'body' => "{{booking_details}}\n\n{{booking_details}}"])->assertSessionHasErrors('body');
    $this->post($url, ['locale' => 'en', 'body' => 'Your booking: {{booking_details}}'])->assertSessionHasErrors('body');
    $this->post($url, ['locale' => 'en', 'body' => "Dear {{guest_name}},\n\n{{booking_details}}\n\nSee you on {{arrival_date}}."])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('settings.confirmation-letter.letters.documents.edit', [$property->code, $letter->id, 'locale' => 'en']));

    expect($letter->versions()->forLocale(Locale::English)->max('version'))->toBe(2)
        ->and(Activity::query()->where('event', 'confirmation_letter.published')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'registration_terms.published')->count())->toBe(0);
});

test('a room type can use a letter of its own kind only, and a letter it uses cannot be deleted', function () {
    [$owner, $property, $letter] = letterProperty();
    $terms = $property->termsDocuments()->ofKind(TermsDocumentKind::RegistrationTerms)->sole();
    $roomType = RoomType::factory()->for($property)->create();
    $payload = fn (?int $letterId): array => [
        'name' => $roomType->name, 'sell_unit' => $roomType->sell_unit->value, 'max_adults' => 2, 'max_children' => 0,
        'base_occupancy' => 2, 'letter_document_id' => $letterId,
    ];
    $other = TermsDocument::factory()->for($property)->letter()->create(['name' => 'Dorm guests']);
    $url = route('settings.room-types.update', [$property->code, $roomType->id]);

    $this->actingAs($owner)->put($url, $payload($terms->id))->assertSessionHasErrors('letter_document_id');
    $this->put($url, $payload($other->id))->assertSessionHasNoErrors();
    expect($roomType->refresh()->letter_document_id)->toBe($other->id);

    $this->delete(letterUrl($property, 'settings.confirmation-letter.letters.documents.destroy', [$other->id]));
    expect(TermsDocument::query()->whereKey($other->id)->exists())->toBeTrue();

    $this->put($url, $payload(null))->assertSessionHasNoErrors();
    $this->delete(letterUrl($property, 'settings.confirmation-letter.letters.documents.destroy', [$other->id]))
        ->assertRedirect(letterUrl($property));
    expect(TermsDocument::query()->whereKey($other->id)->exists())->toBeFalse()
        ->and($letter->exists)->toBeTrue();
});

test('the room type page lists letters only when there is a second one', function () {
    [$owner, $property] = letterProperty();
    $roomType = RoomType::factory()->for($property)->create();
    $url = route('settings.room-types.edit', [$property->code, $roomType->id]);

    $this->actingAs($owner)
        ->get($url)
        ->assertInertia(fn (Assert $page) => $page->where('letterDocuments', [])->where('roomType.letterDocumentId', null));

    TermsDocument::factory()->for($property)->letter()->create();

    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('letterDocuments', 2)->where('termsDocuments', []));
});
