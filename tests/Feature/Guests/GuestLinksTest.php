<?php

use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Guests\BringGuestToProperty;
use App\Actions\Guests\MergeGuests;
use App\Actions\Guests\UpdateGuest;
use App\Actions\Platform\RemovePropertyFromGroup;
use App\Data\Guests\GuestOptionData;
use App\Enums\DefaultRoleEnum;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitGuest;
use App\Models\User;
use App\Services\Guests\GuestDirectory;
use App\Services\Guests\LinkedGuests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/GroupSetup.php';

/**
 * @param  array<string, mixed>  $setup
 */
function linkTo(array $setup, Guest $guest, Property $property): Guest
{
    return app(BringGuestToProperty::class)($setup['manager'], $guest, $property);
}

test('the kept guest takes the link of the merged guest, so later edits reach the other property', function () {
    $setup = groupSetup();
    $kept = Guest::factory()->for($setup['sepilok'])->create();
    $merged = Guest::factory()->for($setup['sepilok'])->create();
    $linked = linkTo($setup, $merged, $setup['kinabatangan']);

    expect(app(MergeGuests::class)($setup['sepilokOwner'], $kept, $merged))->toBeTrue()
        ->and($kept->refresh()->shared_key)->toBe($linked->shared_key)
        ->and($merged->refresh()->shared_key)->toBeNull();

    app(UpdateGuest::class)($setup['manager'], $kept, ['full_name' => 'Anna Weber']);

    expect($linked->refresh()->full_name)->toBe('Anna Weber');
});

test('a merge fills the empty details of the linked guest and replaces none', function () {
    Storage::fake('local', ['serve' => true]);
    $setup = groupSetup();
    $kept = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber', 'phone' => '+60123456789', 'email' => null]);
    GuestIdentityDocument::factory()->for($kept)->passport()->create(['number' => 'A1111111']);
    $linked = linkTo($setup, $kept, $setup['kinabatangan']);
    $linked->forceFill(['phone' => '+60198765432'])->save();
    $merged = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Ana Weber', 'email' => 'anna@example.com']);
    GuestIdentityDocument::factory()->for($merged)->passport()->create(['number' => 'B2222222'])
        ->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(GuestIdentityDocument::FRONT_SCAN);

    app(MergeGuests::class)($setup['sepilokOwner'], $kept, $merged);

    $linked->refresh();
    $documents = $linked->documents()->orderBy('id')->get();
    expect($linked->full_name)->toBe('Anna Weber')
        ->and($linked->phone)->toBe('+60198765432')
        ->and($linked->email)->toBe('anna@example.com')
        ->and($documents->pluck('number')->all())->toBe(['A1111111', 'B2222222'])
        ->and($documents[1]->hasMedia(GuestIdentityDocument::FRONT_SCAN))->toBeFalse();
});

test('two links become one, and a second guest at the same property gets no more edits and no new copy', function () {
    $setup = groupSetup();
    $third = Property::factory()->create(['property_group_id' => $setup['sepilok']->property_group_id]);
    $kept = Guest::factory()->for($setup['sepilok'])->create();
    $merged = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Ana Weber', 'phone' => '+60123456789']);
    $keptLinked = linkTo($setup, $kept, $setup['kinabatangan']);
    $otherLinked = linkTo($setup, $merged, $setup['kinabatangan']);
    $joined = linkTo($setup, $merged, $third);

    app(MergeGuests::class)($setup['sepilokOwner'], $kept, $merged);

    $key = $kept->refresh()->shared_key;
    expect($key)->toBe($keptLinked->refresh()->shared_key)
        ->and($joined->refresh()->shared_key)->toBe($key)
        ->and(Activity::query()->where('event', 'guest.unlinked')->sole()->subject_id)->toBe($otherLinked->id);

    app(UpdateGuest::class)($setup['manager'], $kept, ['full_name' => 'Anna Weber', 'phone' => null]);

    expect($joined->refresh()->full_name)->toBe('Anna Weber')
        ->and($otherLinked->refresh()->full_name)->toBe('Ana Weber')
        ->and($otherLinked->phone)->toBe('+60123456789')
        ->and(app(LinkedGuests::class)->propertyNames($otherLinked))->toBe([])
        ->and(linkTo($setup, $otherLinked, $setup['sepilok'])->id)->toBe($kept->id);

    app(MergeGuests::class)($setup['kinabatanganOwner'], $keptLinked, $otherLinked);

    expect(Guest::query()->whereNotNull('shared_key')->pluck('shared_key')->unique()->all())->toBe([$key])
        ->and(Guest::query()->whereNotNull('shared_key')->whereNotNull('merged_into_id')->exists())->toBeFalse();
});

test('two links become one when the second property keeps the other guest', function () {
    $setup = groupSetup();
    $kept = Guest::factory()->for($setup['sepilok'])->create();
    $merged = Guest::factory()->for($setup['sepilok'])->create();
    $keptLinked = linkTo($setup, $kept, $setup['kinabatangan']);
    $otherLinked = linkTo($setup, $merged, $setup['kinabatangan']);
    app(MergeGuests::class)($setup['sepilokOwner'], $kept, $merged);

    app(MergeGuests::class)($setup['kinabatanganOwner'], $otherLinked, $keptLinked);

    expect($kept->refresh()->shared_key)->not->toBeNull()->toBe($otherLinked->refresh()->shared_key)
        ->and($merged->refresh()->shared_key)->toBeNull()
        ->and($keptLinked->refresh()->shared_key)->toBeNull();

    app(UpdateGuest::class)($setup['manager'], $kept, ['full_name' => 'Anna Weber']);

    expect($otherLinked->refresh()->full_name)->toBe('Anna Weber');
});

test('a merge fills the address of the linked guest only when it fits', function (?string $city, ?string $street) {
    $setup = groupSetup();
    $noAddress = ['address_line1' => null, 'address_line2' => null, 'city' => null, 'state' => null, 'state_code' => null, 'postal_code' => null, 'country_code' => null];
    $kept = Guest::factory()->for($setup['sepilok'])->create($noAddress);
    $linked = linkTo($setup, $kept, $setup['kinabatangan']);
    $linked->forceFill(['city' => $city])->save();
    $merged = Guest::factory()->for($setup['sepilok'])->create([...$noAddress, 'address_line1' => 'Main Street 1', 'city' => 'Berlin']);

    app(MergeGuests::class)($setup['sepilokOwner'], $kept, $merged);

    expect($linked->refresh()->address_line1)->toBe($street)
        ->and($linked->city)->toBe($city ?? 'Berlin');
})->with([
    'no address' => [null, 'Main Street 1'],
    'the same city' => ['Berlin', 'Main Street 1'],
    'another city' => ['Hamburg', null],
]);

test('a trip gets a new linked copy when the guest kept by a merge was archived', function () {
    $setup = groupSetup();
    $kept = Guest::factory()->for($setup['sepilok'])->create();
    $merged = Guest::factory()->for($setup['sepilok'])->create();
    linkTo($setup, $kept, $setup['kinabatangan']);
    $otherLinked = linkTo($setup, $merged, $setup['kinabatangan']);
    app(MergeGuests::class)($setup['sepilokOwner'], $kept, $merged);
    app(AnonymizeGuest::class)($setup['sepilokOwner'], $kept);

    $copy = linkTo($setup, $otherLinked, $setup['sepilok']);

    expect($copy->id)->not->toBe($kept->id)->not->toBe($merged->id)
        ->and($copy->shared_key)->not->toBeNull()->toBe($otherLinked->refresh()->shared_key);
});

test('a merge with sharing off moves the link and copies no details', function () {
    $setup = groupSetup();
    $kept = Guest::factory()->for($setup['sepilok'])->create(['email' => 'anna@example.com']);
    $merged = Guest::factory()->for($setup['sepilok'])->create(['email' => null]);
    $linked = linkTo($setup, $merged, $setup['kinabatangan']);
    $setup['sepilok']->group->update(['share_guest_profiles' => false]);

    app(MergeGuests::class)($setup['sepilokOwner'], $kept, $merged);

    expect($kept->refresh()->shared_key)->toBe($linked->refresh()->shared_key)
        ->and($linked->email)->toBeNull();
});

test('a refused merge keeps the links', function () {
    $setup = groupSetup();
    $merged = Guest::factory()->for($setup['sepilok'])->create();
    $linked = linkTo($setup, $merged, $setup['kinabatangan']);

    expect(app(MergeGuests::class)($setup['sepilokOwner'], $merged, $linked))->toBeFalse()
        ->and($merged->refresh()->shared_key)->not->toBeNull()->toBe($linked->refresh()->shared_key);
});

test('archiving unlinks only the guest of this property', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber']);
    $linked = linkTo($setup, $guest, $setup['kinabatangan']);

    app(AnonymizeGuest::class)($setup['sepilokOwner'], $guest);

    expect($guest->refresh()->shared_key)->toBeNull()
        ->and($linked->refresh()->full_name)->toBe('Anna Weber')
        ->and($linked->anonymized_at)->toBeNull();
});

test('a refused archive keeps the link', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create();
    linkTo($setup, $guest, $setup['kinabatangan']);
    $stay = ReservationUnit::factory()->for(Reservation::factory()->for($setup['sepilok']))->checkedIn()->create();
    UnitGuest::factory()->for($stay)->create(['guest_id' => $guest->id]);

    expect(app(AnonymizeGuest::class)($setup['sepilokOwner'], $guest))->toBeFalse()
        ->and($guest->refresh()->shared_key)->not->toBeNull();
});

test('the guests of a property that leaves the group are unlinked and keep their details', function () {
    $setup = groupSetup();
    $third = Property::factory()->create(['property_group_id' => $setup['sepilok']->property_group_id]);
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber']);
    $leaving = linkTo($setup, $guest, $setup['kinabatangan']);
    $staying = linkTo($setup, $guest, $third);

    expect(app(RemovePropertyFromGroup::class)(User::factory()->admin()->create(), $setup['kinabatangan']))->toBeTrue()
        ->and($leaving->refresh()->shared_key)->toBeNull()
        ->and($leaving->full_name)->toBe('Anna Weber')
        ->and($staying->refresh()->shared_key)->not->toBeNull()->toBe($guest->refresh()->shared_key)
        ->and(Activity::query()->where('event', 'property-group.property-removed')->sole()->properties['guests_unlinked'])->toBe(1);
});

test('a property that may not leave the group keeps its links', function () {
    $setup = groupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    $linked = linkTo($setup, Guest::factory()->for($setup['sepilok'])->create(), $setup['kinabatangan']);

    expect(app(RemovePropertyFromGroup::class)(User::factory()->admin()->create(), $setup['kinabatangan']))->toBeFalse()
        ->and($linked->refresh()->shared_key)->not->toBeNull();
});

test('the guest page and list name the other properties that have the guest', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber']);
    Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Ben Low']);
    $linked = linkTo($setup, $guest, $setup['kinabatangan']);

    $this->actingAs($setup['sepilokOwner'])
        ->get(route('guests.show', [$setup['sepilok']->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page->where('linkedProperties', ['Tanini Kinabatangan']));
    $this->get(route('guests.index', $setup['sepilok']->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasLinkedGuests', true)
            ->where('guests.data.0.linkedProperties', ['Tanini Kinabatangan'])
            ->where('guests.data.1.linkedProperties', []));

    app(AnonymizeGuest::class)($setup['kinabatanganOwner'], $linked);

    $this->get(route('guests.show', [$setup['sepilok']->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page->where('linkedProperties', []));
});

test('the note names the properties an edit is copied to, and no others', function () {
    $setup = groupSetup();
    $third = Property::factory()->create(['property_group_id' => $setup['sepilok']->property_group_id, 'name' => 'Tanini Danum']);
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber']);
    linkTo($setup, $guest, $setup['kinabatangan']);
    $danum = linkTo($setup, $guest, $third);
    $names = fn (): array => app(LinkedGuests::class)->alsoUpdates(Guest::query()->findOrFail($guest->id));

    expect($names())->toBe(['Tanini Danum', 'Tanini Kinabatangan']);

    app(AnonymizeGuest::class)($setup['sepilokOwner'], $danum);
    expect($names())->toBe(['Tanini Kinabatangan']);

    $setup['sepilok']->group->update(['share_guest_profiles' => false]);
    expect($names())->toBe([])
        ->and(app(LinkedGuests::class)->propertyNames($guest->refresh()))->toBe(['Tanini Kinabatangan']);
});

test('the guest page, the guest search and the duplicate check send the properties an edit is copied to', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber', 'phone' => '+60123456789']);
    Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Zimmer']);
    linkTo($setup, $guest, $setup['kinabatangan']);

    $this->actingAs($setup['sepilokOwner'])
        ->get(route('guests.show', [$setup['sepilok']->code, $guest]))
        ->assertInertia(fn (Assert $page) => $page->where('alsoUpdates', ['Tanini Kinabatangan']));
    $this->getJson(route('guests.search', [$setup['sepilok']->code, 'q' => 'anna']))
        ->assertJsonPath('guests.0.alsoUpdates', ['Tanini Kinabatangan'])
        ->assertJsonPath('guests.1.alsoUpdates', []);
    $this->postJson(route('guests.matches', $setup['sepilok']->code), ['phone' => '+60123456789'])
        ->assertJsonPath('matches.0.alsoUpdates', ['Tanini Kinabatangan']);
});

test('the guest search loads the linked properties of all guests together', function () {
    $setup = groupSetup();
    $count = function () use ($setup): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        app(GuestDirectory::class)->lookup($setup['sepilok'], 'weber')->each(GuestOptionData::fromModel(...));

        return count(DB::getQueryLog());
    };
    $add = fn () => linkTo($setup, Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber']), $setup['kinabatangan']);

    $add();
    $one = $count();
    $add();
    $add();

    expect($count())->toBe($one);
});
