<?php

use App\Actions\Guests\BringGuestToProperty;
use App\Actions\Guests\LinkGuests;
use App\Actions\Guests\SyncLinkedGuests;
use App\Actions\Guests\UnlinkGuest;
use App\Actions\Guests\UpdateGuest;
use App\Enums\PermissionEnum;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Property;
use App\Models\User;
use App\Services\Guests\GuestDifferences;
use App\Services\Guests\GuestMatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/GroupSetup.php';

/**
 * Anna Weber at both properties with the same phone, not linked.
 *
 * @param  array<string, mixed>  $here
 * @param  array<string, mixed>  $there
 * @return array<string, mixed>
 */
function twoAnnas(array $here = [], array $there = []): array
{
    $setup = groupSetup();
    $same = ['full_name' => 'Anna Weber', 'phone' => '+60123456789', 'email' => null, 'nationality_code' => 'DE', 'country_code' => 'DE'];

    return [
        ...$setup,
        'here' => Guest::factory()->for($setup['sepilok'])->create([...$same, ...$here]),
        'there' => Guest::factory()->for($setup['kinabatangan'])->create([...$same, ...$there]),
    ];
}

test('the guest page suggests the same person at another property with the details that differ', function () {
    $setup = twoAnnas(['city' => 'Berlin'], ['full_name' => 'Ana Weber', 'city' => 'Hamburg', 'email' => 'anna@example.com', 'is_vip' => true]);

    $this->actingAs($setup['frontDesk'])
        ->get(route('guests.show', [$setup['sepilok']->code, $setup['here']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('linkSuggestions', 1)
            ->where('linkSuggestions.0.id', $setup['there']->id)
            ->where('linkSuggestions.0.propertyName', 'Tanini Kinabatangan')
            ->where('linkSuggestions.0.isVip', true)
            ->where('linkSuggestions.0.reasons', ['Same phone'])
            ->where('linkSuggestions.0.differences', [
                ['detail' => 'full_name', 'label' => 'Name', 'here' => 'Anna Weber', 'there' => 'Ana Weber'],
                ['detail' => 'address', 'label' => 'Address', 'here' => 'Berlin, Germany', 'there' => 'Hamburg, Germany'],
            ]));
});

test('only a strong match at a property that shares guests is suggested', function (string $case, int $count) {
    $setup = twoAnnas();
    $there = $setup['there'];

    match ($case) {
        'same phone' => null,
        'only the name' => $there->update(['phone' => null]),
        'sharing off' => $setup['sepilok']->group->update(['share_guest_profiles' => false]),
        'archived' => $there->forceFill(['anonymized_at' => now()])->save(),
        'another group' => $there->forceFill(['property_id' => Property::factory()->create()->id])->save(),
        'already linked' => app(LinkGuests::class)($setup['manager'], $setup['here'], $there->id, []),
        'here has another linked guest' => app(BringGuestToProperty::class)($setup['manager'], $there, $setup['sepilok']),
    };

    expect(app(GuestMatcher::class)->atOtherProperties($setup['here']->refresh()))->toHaveCount($count);
})->with([
    ['same phone', 1],
    ['only the name', 0],
    ['sharing off', 0],
    ['archived', 0],
    ['another group', 0],
    ['already linked', 0],
    ['here has another linked guest', 0],
]);

test('the same ID number is a suggestion only for staff who may view documents', function () {
    $setup = twoAnnas([], ['phone' => null, 'full_name' => 'A. Weber']);
    GuestIdentityDocument::factory()->for($setup['here'])->passport()->create(['number' => 'C01X00T47']);
    GuestIdentityDocument::factory()->for($setup['there'])->passport()->create(['number' => 'C01X00T47']);
    $without = User::factory()->for($setup['sepilok'])->withPermissions([PermissionEnum::GuestsView, PermissionEnum::GuestsManage])->create();
    $page = fn (User $user, int $count) => $this->actingAs($user)
        ->get(route('guests.show', [$setup['sepilok']->code, $setup['here']]))
        ->assertInertia(fn (Assert $page) => $page->has('linkSuggestions', $count));

    $page($setup['frontDesk'], 1);
    $page($without, 0);
});

test('front desk links two guests, and both get the chosen and the missing details', function () {
    Storage::fake('local', ['serve' => true]);
    $setup = twoAnnas(
        ['email' => 'old@example.com', 'address_line1' => 'Main Street 1', 'city' => 'Berlin', 'is_vip' => true],
        ['full_name' => 'Ana Weber', 'email' => 'anna@example.com', 'city' => 'Hamburg', 'date_of_birth' => '1990-05-04', 'blacklisted_at' => now(), 'blacklist_reason' => 'No-show'],
    );
    GuestIdentityDocument::factory()->for($setup['here'])->passport()->create(['number' => 'A1111111'])
        ->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(GuestIdentityDocument::FRONT_SCAN);
    GuestIdentityDocument::factory()->for($setup['there'])->passport()->create(['number' => 'B2222222']);

    $this->actingAs($setup['frontDesk'])
        ->post(route('guests.link.store', [$setup['sepilok']->code, $setup['here']]), [
            'other_guest_id' => $setup['there']->id,
            'choices' => ['full_name' => 'here', 'email' => 'there', 'address' => 'there'],
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success');

    $here = $setup['here']->refresh();
    $there = $setup['there']->refresh();
    expect($here->shared_key)->not->toBeNull()->toBe($there->shared_key);

    foreach ([$here, $there] as $guest) {
        expect($guest->full_name)->toBe('Anna Weber')
            ->and($guest->name_key)->toBe('anna weber')
            ->and($guest->email)->toBe('anna@example.com')
            ->and($guest->city)->toBe('Hamburg')
            ->and($guest->address_line1)->toBeNull()
            ->and($guest->date_of_birth->toDateString())->toBe('1990-05-04')
            ->and($guest->documents()->get()->pluck('number')->sort()->values()->all())->toBe(['A1111111', 'B2222222']);
    }

    expect($here->is_vip)->toBeTrue()
        ->and($here->blacklisted_at)->toBeNull()
        ->and($there->is_vip)->toBeTrue()
        ->and($there->blacklist_reason)->toBe('No-show')
        ->and($there->documents()->get()->filter->hasMedia(GuestIdentityDocument::FRONT_SCAN))->toBeEmpty()
        ->and(Activity::query()->where('event', 'guest.linked')->pluck('subject_id')->sort()->values()->all())->toBe(collect([$here->id, $there->id])->sort()->values()->all());

    app(UpdateGuest::class)($setup['manager'], $here, ['city' => 'Munich']);
    expect($there->refresh()->city)->toBe('Munich');
});

test('linking joins the guests that each one was linked to', function () {
    $setup = twoAnnas();
    $danum = Property::factory()->create(['property_group_id' => $setup['sepilok']->property_group_id]);
    $third = app(BringGuestToProperty::class)($setup['manager'], $setup['there'], $danum);

    $this->actingAs($setup['frontDesk'])
        ->get(route('guests.show', [$setup['sepilok']->code, $setup['here']]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('linkSuggestions', fn ($suggestions): bool => $suggestions->firstWhere('id', $setup['there']->id)['linkedProperties'] === [$danum->name]));

    expect(app(LinkGuests::class)($setup['manager'], $setup['here'], $setup['there']->id, []))->toBeTrue()
        ->and($third->refresh()->shared_key)->toBe($setup['here']->refresh()->shared_key)
        ->and($setup['there']->refresh()->shared_key)->toBe($third->shared_key);
});

test('a link that is not allowed writes nothing', function (string $case) {
    $setup = twoAnnas(['city' => 'Berlin'], ['city' => $case === 'no choice for a differing detail' ? 'Hamburg' : 'Berlin', 'email' => 'anna@example.com']);
    $otherId = $setup['there']->id;

    match ($case) {
        'no choice for a differing detail' => null,
        'sharing off' => $setup['sepilok']->group->update(['share_guest_profiles' => false]),
        'another group' => $setup['there']->forceFill(['property_id' => Property::factory()->create()->id])->save(),
        'archived' => $setup['there']->forceFill(['anonymized_at' => now()])->save(),
        'same property' => $setup['there']->forceFill(['property_id' => $setup['sepilok']->id])->save(),
        'two guests of one property in the link' => app(BringGuestToProperty::class)($setup['manager'], $setup['there'], $setup['sepilok']),
        'unknown guest' => $otherId = 0,
    };
    $rows = fn (): array => DB::table('guests')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    $before = $rows();

    $this->actingAs($setup['frontDesk'])
        ->post(route('guests.link.store', [$setup['sepilok']->code, $setup['here']]), ['other_guest_id' => $otherId])
        ->assertInertiaFlash('toast.type', 'error');

    expect($rows())->toBe($before)
        ->and(Activity::query()->where('event', 'guest.linked')->exists())->toBeFalse();
})->with(['no choice for a differing detail', 'sharing off', 'another group', 'archived', 'same property', 'two guests of one property in the link', 'unknown guest']);

test('unlinking one guest keeps the details and leaves the others linked', function () {
    $setup = twoAnnas();
    $danum = Property::factory()->create(['property_group_id' => $setup['sepilok']->property_group_id]);
    app(LinkGuests::class)($setup['manager'], $setup['here'], $setup['there']->id, []);
    $third = app(BringGuestToProperty::class)($setup['manager'], $setup['here']->refresh(), $danum);

    $this->actingAs($setup['frontDesk'])
        ->delete(route('guests.link.destroy', [$setup['sepilok']->code, $setup['here']]))
        ->assertInertiaFlash('toast.type', 'success');

    expect($setup['here']->refresh()->shared_key)->toBeNull()
        ->and($setup['here']->full_name)->toBe('Anna Weber')
        ->and($third->refresh()->shared_key)->not->toBeNull()->toBe($setup['there']->refresh()->shared_key)
        ->and(app(UnlinkGuest::class)($setup['manager'], $setup['here']))->toBeFalse();

    app(UpdateGuest::class)($setup['manager'], $setup['here'], ['city' => 'Munich']);
    expect($setup['there']->refresh()->city)->not->toBe('Munich');
});

test('linking and unlinking need guests.manage and a guest of the property', function () {
    $setup = twoAnnas();
    $viewer = User::factory()->for($setup['sepilok'])->withPermissions([PermissionEnum::GuestsView])->create();
    $body = ['other_guest_id' => $setup['there']->id];

    $this->actingAs($viewer);
    $this->get(route('guests.show', [$setup['sepilok']->code, $setup['here']]))->assertInertia(fn (Assert $page) => $page->has('linkSuggestions', 0));
    $this->post(route('guests.link.store', [$setup['sepilok']->code, $setup['here']]), $body)->assertForbidden();
    $this->delete(route('guests.link.destroy', [$setup['sepilok']->code, $setup['here']]))->assertForbidden();

    $this->actingAs($setup['frontDesk'])
        ->post(route('guests.link.store', [$setup['sepilok']->code, $setup['there']]), $body)->assertNotFound();
});

test('the details to choose are exactly the details that linked guests share', function () {
    expect(Arr::flatten(GuestDifferences::DETAILS))->toEqualCanonicalizing(SyncLinkedGuests::FIELDS);
});

test('an address is filled only when it fits, and an email in other capitals is the same', function () {
    $here = new Guest(['full_name' => 'Anna', 'email' => 'Anna@Example.com', 'country_code' => 'DE', 'city' => 'Berlin']);
    $there = new Guest(['full_name' => 'Anna', 'email' => 'anna@example.com', 'country_code' => 'DE', 'address_line1' => 'Main Street 1']);
    $differences = new GuestDifferences;

    expect($differences->conflicts($here, $there))->toBe([])
        ->and($differences->resolve($here, $there, []))->toMatchArray(['city' => 'Berlin', 'address_line1' => 'Main Street 1']);

    $there->city = 'Hamburg';

    expect($differences->conflicts($here, $there))->toBe(['address'])
        ->and($differences->resolve($here, $there, []))->toBeNull()
        ->and($differences->resolve($here, $there, ['address' => 'here']))->toMatchArray(['city' => 'Berlin', 'address_line1' => null]);
});
