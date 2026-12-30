<?php

use App\Actions\Concierge\SaveConciergeIdentity;
use App\Actions\Guests\AddIdentityDocument;
use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Guests\BringGuestToProperty;
use App\Actions\Guests\MergeGuests;
use App\Actions\Guests\RemoveIdentityDocument;
use App\Actions\Guests\SetGuestDetails;
use App\Actions\Guests\SetGuestTaxDetails;
use App\Actions\Guests\UpdateGuest;
use App\Actions\Guests\UpdateIdentityDocument;
use App\Actions\Kiosk\SaveStayIdentity;
use App\Data\Guests\IdentityDocumentInputData;
use App\Data\Kiosk\KioskIdentityData;
use App\Enums\IdentityDocumentType;
use App\Enums\WebhookEvent;
use App\Jobs\BroadcastWebhookJob;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Kiosk;
use App\Models\Property;
use App\Models\PropertyGroup;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Tag;
use App\Models\WebhookEndpoint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/GroupSetup.php';
require_once __DIR__.'/../Support/TaxWaiverSetup.php';

/**
 * A guest at Sepilok and the linked guest at Kinabatangan.
 *
 * @param  array<string, mixed>  $attributes
 * @return array<string, mixed>
 */
function linkedGuestsSetup(array $attributes = []): array
{
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Ana Weber', 'phone' => '+60123456789', 'nationality_code' => 'DE', ...$attributes]);

    return [...$setup, 'guest' => $guest, 'linked' => app(BringGuestToProperty::class)($setup['manager'], $guest, $setup['kinabatangan'])];
}

function passportInput(string $number, IdentityDocumentType $type = IdentityDocumentType::Passport): IdentityDocumentInputData
{
    return new IdentityDocumentInputData(type: $type, number: $number, issuingCountryCode: 'DE', expiresOn: '2030-05-01');
}

test('an edit copies only the changed fields to the linked guest, either way round', function () {
    $setup = linkedGuestsSetup(['city' => 'Berlin']);
    $setup['linked']->forceFill(['city' => 'Hamburg'])->save();

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['full_name' => 'Anna Weber', 'phone' => null, 'city' => 'Berlin']);

    $linked = $setup['linked']->fresh();
    expect($linked->full_name)->toBe('Anna Weber')
        ->and($linked->name_key)->toBe($setup['guest']->fresh()->name_key)
        ->and($linked->phone)->toBeNull()
        ->and($linked->city)->toBe('Hamburg');

    app(UpdateGuest::class)($setup['kinabatanganOwner'], $linked, ['email' => 'anna@example.com']);

    expect($setup['guest']->fresh()->email)->toBe('anna@example.com');
});

test('the linked guest gets its own log entry with the property of the edit and no values', function () {
    $setup = linkedGuestsSetup();

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['full_name' => 'Anna Weber']);

    $log = Activity::query()->where('event', 'guest.updated')->where('subject_id', $setup['linked']->id)->sole();
    expect($log->properties->all())->toBe(['property_id' => $setup['kinabatangan']->id, 'changed' => ['full_name'], 'from_property_id' => $setup['sepilok']->id])
        ->and($log->causer_id)->toBe($setup['manager']->id);
});

test('an edit that changes nothing is not logged on the linked guest', function () {
    $setup = linkedGuestsSetup();

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['full_name' => 'Ana Weber']);

    expect(Activity::query()->where('event', 'guest.updated')->where('subject_id', $setup['linked']->id)->exists())->toBeFalse();
});

test('a profile edit does not copy tags or the VIP mark', function () {
    $setup = linkedGuestsSetup();
    $setup['linked']->tags()->attach(Tag::factory()->for($setup['kinabatangan'])->create(['name' => 'Corporate']));
    $setup['linked']->forceFill(['is_vip' => true])->save();

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['full_name' => 'Anna Weber'], ['Honeymoon']);

    $linked = $setup['linked']->fresh();
    expect($linked->tags()->pluck('name')->all())->toBe(['Corporate'])
        ->and($linked->is_vip)->toBeTrue()
        ->and($setup['guest']->fresh()->is_vip)->toBeFalse();
});

test('a changed nationality is copied and a cleared one is not', function () {
    $setup = linkedGuestsSetup();

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['nationality_code' => 'AT']);
    expect($setup['linked']->fresh()->nationality_code)->toBe('AT');

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['nationality_code' => null, 'phone' => null]);

    expect($setup['guest']->fresh()->nationality_code)->toBeNull()
        ->and($setup['linked']->fresh()->nationality_code)->toBe('AT')
        ->and($setup['linked']->fresh()->phone)->toBeNull();
});

test('details from a reader or the guest, and a tax number and ID from an e-invoice, are copied', function () {
    $setup = linkedGuestsSetup();

    app(SetGuestDetails::class)($setup['guest'], ['full_name' => 'Anna Weber'], keepExisting: false);
    app(SetGuestTaxDetails::class)($setup['guest'], 'IG12345678900', IdentityDocumentType::Passport, 'C01X00T47');

    $linked = $setup['linked']->fresh();
    expect($linked->full_name)->toBe('Anna Weber')
        ->and($linked->tin)->toBe('IG12345678900')
        ->and($linked->documents()->sole()->number)->toBe('C01X00T47');
});

test('a reader that fills blanks does not replace a detail the linked guest has', function () {
    $setup = linkedGuestsSetup(['nationality_code' => null, 'email' => null]);
    $setup['linked']->forceFill(['nationality_code' => 'AT'])->save();

    app(SetGuestDetails::class)($setup['guest'], ['nationality_code' => 'DE', 'email' => 'anna@example.com'], keepExisting: true);

    expect($setup['guest']->fresh()->nationality_code)->toBe('DE')
        ->and($setup['linked']->fresh()->nationality_code)->toBe('AT')
        ->and($setup['linked']->fresh()->email)->toBe('anna@example.com');
});

test('a new ID document is copied without its scan, and a later one is added beside it', function () {
    Storage::fake('local', ['serve' => true]);
    $setup = linkedGuestsSetup();

    app(AddIdentityDocument::class)($setup['manager'], $setup['guest'], passportInput('C01X00T47'), UploadedFile::fake()->image('front.jpg'));

    $copy = $setup['linked']->documents()->sole();
    expect($copy->number)->toBe('C01X00T47')
        ->and($copy->expires_on->toDateString())->toBe('2030-05-01')
        ->and($copy->hasMedia(GuestIdentityDocument::FRONT_SCAN))->toBeFalse();

    app(AddIdentityDocument::class)($setup['manager'], $setup['guest'], passportInput('C99X00T47'));

    expect($setup['linked']->documents()->orderBy('id')->get()->pluck('number')->all())->toBe(['C01X00T47', 'C99X00T47']);
});

test('correcting a number to one the linked guest has does not add it twice', function () {
    $setup = linkedGuestsSetup();
    GuestIdentityDocument::factory()->for($setup['linked'])->passport()->create(['number' => 'C01X00T47']);
    $wrong = app(AddIdentityDocument::class)($setup['manager'], $setup['guest'], passportInput('C99X00T47'));

    app(UpdateIdentityDocument::class)($setup['manager'], $wrong, passportInput('C01X00T47'));

    expect($setup['linked']->documents()->orderBy('id')->get()->pluck('number')->all())->toBe(['C01X00T47', 'C99X00T47']);
});

test('an ID typed by a guest at the kiosk or on the concierge page never replaces the one at the other property', function (Closure $save) {
    $setup = linkedGuestsSetup();
    GuestIdentityDocument::factory()->for($setup['linked'])->passport()->create(['number' => 'C01X00T47', 'expires_on' => '2031-01-01']);
    $stay = ReservationUnit::factory()->for(Reservation::factory()->for($setup['sepilok'])->create(['booker_guest_id' => $setup['guest']->id]))->create();
    $read = fn (string $number): KioskIdentityData => new KioskIdentityData(new IdentityDocumentInputData(IdentityDocumentType::Passport, $number, null, null), 'Anna Weber', null, null, null);

    $save($setup, $stay, $read('C01X00T47'));
    $save($setup, $stay, $read('C99X00T47'));

    $documents = $setup['linked']->documents()->orderBy('id')->get();
    expect($setup['guest']->documents()->count())->toBe(2)
        ->and($documents->pluck('number')->all())->toBe(['C01X00T47', 'C99X00T47'])
        ->and($documents[0]->expires_on->toDateString())->toBe('2031-01-01');
})->with([
    'kiosk' => [fn (array $setup, ReservationUnit $stay, KioskIdentityData $data) => app(SaveStayIdentity::class)(Kiosk::factory()->for($setup['sepilok'])->create(), $stay, $data)],
    'concierge page' => [fn (array $setup, ReservationUnit $stay, KioskIdentityData $data) => app(SaveConciergeIdentity::class)($stay, $data)],
]);

test('a changed ID document updates the same document of the linked guest and keeps its scan', function () {
    Storage::fake('local', ['serve' => true]);
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create();
    GuestIdentityDocument::factory()->for($guest)->passport()->create(['number' => 'A1111111']);
    $second = GuestIdentityDocument::factory()->for($guest)->passport()->create(['number' => 'B2222222']);
    $linked = app(BringGuestToProperty::class)($setup['manager'], $guest, $setup['kinabatangan']);
    $linked->documents()->get()->firstWhere('number', 'B2222222')->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(GuestIdentityDocument::FRONT_SCAN);

    app(UpdateIdentityDocument::class)($setup['manager'], $second, passportInput('C3333333'));

    $documents = $linked->documents()->orderBy('id')->get();
    expect($documents->pluck('number')->all())->toBe(['A1111111', 'C3333333'])
        ->and($documents[1]->hasMedia(GuestIdentityDocument::FRONT_SCAN))->toBeTrue()
        ->and($guest->documents()->orderBy('id')->get()->pluck('number')->all())->toBe(['A1111111', 'C3333333'])
        ->and(Activity::query()->where('event', 'guest.document_updated')->where('subject_id', $linked->id)->sole()->properties['from_property_id'])->toBe($setup['sepilok']->id);
});

test('saving an ID document with no changed field writes nothing at the other property', function () {
    $setup = linkedGuestsSetup();
    $document = app(AddIdentityDocument::class)($setup['manager'], $setup['guest'], passportInput('C01X00T47'));

    app(UpdateIdentityDocument::class)($setup['manager'], $document, passportInput('C01X00T47'));

    expect(Activity::query()->where('event', 'guest.document_updated')->where('subject_id', $setup['linked']->id)->exists())->toBeFalse();
});

test('removing an ID document leaves the one at the other property', function () {
    $setup = linkedGuestsSetup();
    $document = app(AddIdentityDocument::class)($setup['manager'], $setup['guest'], passportInput('C01X00T47'));

    app(RemoveIdentityDocument::class)($setup['manager'], $document);

    expect($setup['guest']->documents()->count())->toBe(0)
        ->and($setup['linked']->documents()->count())->toBe(1);
});

test('nothing is copied when the group does not share or the property left it', function (Closure $change) {
    $setup = linkedGuestsSetup();
    $change($setup);

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['full_name' => 'Anna Weber']);
    app(AddIdentityDocument::class)($setup['manager'], $setup['guest'], passportInput('C01X00T47'));

    expect($setup['guest']->fresh()->full_name)->toBe('Anna Weber')
        ->and($setup['linked']->fresh()->full_name)->toBe('Ana Weber')
        ->and($setup['linked']->documents()->count())->toBe(0);
})->with([
    'sharing is off' => [fn (array $setup) => PropertyGroup::query()->update(['share_guest_profiles' => false])],
    'the property left the group' => [fn (array $setup) => $setup['kinabatangan']->forceFill(['property_group_id' => null])->save()],
]);

test('a merged or anonymized linked guest gets no details back', function (Closure $close) {
    $setup = linkedGuestsSetup();
    $close($setup);
    $name = $setup['linked']->fresh()->full_name;

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['full_name' => 'Anna Weber', 'phone' => '+60198765432']);

    expect($setup['linked']->fresh()->full_name)->toBe($name)
        ->and($setup['linked']->fresh()->phone)->toBeNull();
})->with([
    'merged' => [fn (array $setup) => app(MergeGuests::class)($setup['kinabatanganOwner'], Guest::factory()->for($setup['kinabatangan'])->create(), $setup['linked'])],
    'anonymized' => [fn (array $setup) => app(AnonymizeGuest::class)($setup['kinabatanganOwner'], $setup['linked'])],
]);

test('a nationality change leaves the charges posted at the other property and counts from the next night', function () {
    $stay = wtSetup();
    $stay['tourism']->forceFill(['foreign_guests_only' => true])->save();
    $stay['property']->forceFill(['country_code' => 'MY', 'property_group_id' => PropertyGroup::factory()->create()->id])->save();
    $other = Property::factory()->create(['property_group_id' => $stay['property']->property_group_id]);
    $inHouse = $stay['reservation']->booker;
    $inHouse->forceFill(['nationality_code' => 'DE'])->save();
    $guest = app(BringGuestToProperty::class)($stay['user'], $inHouse, $other);
    wtPostNight($stay, '2026-10-12');
    $posted = FolioLine::query()->orderBy('id')->get()->toArray();

    app(UpdateGuest::class)(null, $guest, ['nationality_code' => 'MY']);

    expect($inHouse->fresh()->nationality_code)->toBe('MY')
        ->and($posted)->not->toBeEmpty()
        ->and(FolioLine::query()->orderBy('id')->get()->toArray())->toBe($posted)
        ->and(wtLiveTaxes())->toBe(['Service Tax' => '8.00', 'Tourism tax' => '10.00']);

    wtPostNight([...$stay, 'unit' => $stay['unit']->fresh()], '2026-10-13');

    expect(wtLiveTaxes())->toBe(['Service Tax' => '16.00', 'Tourism tax' => '10.00']);
});

test('each guest that changes sends the webhook of its own property', function () {
    $setup = linkedGuestsSetup();
    WebhookEndpoint::factory()->hearing([WebhookEvent::GuestUpdated])->create();
    Queue::fake();

    app(UpdateGuest::class)($setup['manager'], $setup['guest'], ['full_name' => 'Anna Weber']);

    Queue::assertPushed(BroadcastWebhookJob::class, 2);

    foreach (['sepilok' => 'guest', 'kinabatangan' => 'linked'] as $lodge => $guest) {
        Queue::assertPushed(BroadcastWebhookJob::class, fn (BroadcastWebhookJob $job): bool => $job->propertyId === $setup[$lodge]->id && $job->subjectId === $setup[$guest]->id);
    }
});
