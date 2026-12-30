<?php

use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Guests\BringGuestToProperty;
use App\Actions\Guests\MergeGuests;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Property;
use App\Models\PropertyGroup;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support/GroupSetup.php';

/**
 * @param  array<string, mixed>  $setup
 */
function bringToKinabatangan(array $setup, Guest $guest): Guest
{
    return app(BringGuestToProperty::class)($setup['manager'], $guest, $setup['kinabatangan']);
}

test('a guest brought to a property of the group is a linked copy with the shared details, the VIP mark and the ID, without the scan', function () {
    Storage::fake('local', ['serve' => true]);
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->vip()->create(['full_name' => 'Anna Weber', 'phone' => '+60123456789', 'tin' => 'IG12345678900']);
    $document = GuestIdentityDocument::factory()->for($guest)->passport()->create(['number' => 'C01X00T47', 'issuing_country_code' => 'DE', 'expires_on' => '2030-05-01']);
    $document->addMedia(UploadedFile::fake()->image('front.jpg'))->toMediaCollection(GuestIdentityDocument::FRONT_SCAN);

    $copy = bringToKinabatangan($setup, $guest);

    expect($copy->property_id)->toBe($setup['kinabatangan']->id)
        ->and($copy->full_name)->toBe('Anna Weber')
        ->and($copy->phone)->toBe('+60123456789')
        ->and($copy->tin)->toBe('IG12345678900')
        ->and($copy->fresh()->is_vip)->toBeTrue()
        ->and($copy->shared_key)->toBeUuid()->toBe($guest->fresh()->shared_key);

    $copied = $copy->documents()->sole();
    expect($copied->type)->toBe($document->type)
        ->and($copied->number)->toBe('C01X00T47')
        ->and($copied->issuing_country_code)->toBe('DE')
        ->and($copied->expires_on->toDateString())->toBe('2030-05-01')
        ->and($copied->getMedia(GuestIdentityDocument::FRONT_SCAN))->toBeEmpty();
});

test('the guest already linked at the property is used again', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create();
    $copy = bringToKinabatangan($setup, $guest);

    $again = bringToKinabatangan($setup, $guest);

    expect($again->id)->toBe($copy->id)
        ->and(Guest::query()->count())->toBe(2);
});

test('the linked guests are locked before a copy is made, so two bookings cannot add the same person twice', function () {
    $setup = groupSetup();
    $third = Property::factory()->create(['property_group_id' => $setup['sepilok']->property_group_id]);
    $guest = Guest::factory()->for($setup['sepilok'])->create();
    $linked = bringToKinabatangan($setup, $guest);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query;
    });

    app(BringGuestToProperty::class)($setup['manager'], $linked, $third);

    $lock = array_find_key($queries, fn (QueryExecuted $query): bool => str_contains($query->sql, 'for update'));
    $insert = array_find_key($queries, fn (QueryExecuted $query): bool => str_starts_with($query->sql, 'insert into "guests"'));
    expect($lock)->toBeLessThan($insert)
        ->and($queries[$lock]->sql)->toContain('"shared_key" in')
        ->and($queries[$lock]->bindings)->toContain($guest->fresh()->shared_key);
});

test('a guest is a plain copy with no link and no ID when the two properties do not share guests', function (Closure $change) {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber']);
    GuestIdentityDocument::factory()->for($guest)->create();
    $change($setup);

    $copy = bringToKinabatangan($setup, $guest);

    expect($copy->full_name)->toBe('Anna Weber')
        ->and($copy->shared_key)->toBeNull()
        ->and($copy->documents()->count())->toBe(0)
        ->and($guest->fresh()->shared_key)->toBeNull();
})->with([
    'sharing is off' => [fn (array $setup) => $setup['sepilok']->group->update(['share_guest_profiles' => false])],
    'another group' => [fn (array $setup) => $setup['kinabatangan']->forceFill(['property_group_id' => PropertyGroup::factory()->create()->id])->save()],
    'no group' => [fn (array $setup) => Property::query()->update(['property_group_id' => null])],
]);

test('a guest linked before sharing was turned off is not used again', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create();
    $linked = bringToKinabatangan($setup, $guest);
    $setup['sepilok']->group->update(['share_guest_profiles' => false]);

    $copy = bringToKinabatangan($setup, $guest);

    expect($copy->id)->not->toBe($linked->id)
        ->and($copy->shared_key)->toBeNull();
});

test('a guest at their own property is used as is, with or without sharing', function (bool $sharing) {
    $setup = groupSetup();
    $setup['kinabatangan']->group->update(['share_guest_profiles' => $sharing]);
    $guest = Guest::factory()->for($setup['kinabatangan'])->create();

    expect(bringToKinabatangan($setup, $guest)->id)->toBe($guest->id)
        ->and(Guest::query()->count())->toBe(1);
})->with(['sharing on' => true, 'sharing off' => false]);

test('a linked guest that was merged is replaced by the guest that was kept', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create();
    $linked = bringToKinabatangan($setup, $guest);
    $kept = Guest::factory()->for($setup['kinabatangan'])->create();
    app(MergeGuests::class)($setup['kinabatanganOwner'], $kept, $linked);

    expect(bringToKinabatangan($setup, $guest)->id)->toBe($kept->id);
});

test('an anonymized linked guest gives up the link to a new copy and gets no details back', function () {
    $setup = groupSetup();
    $guest = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber', 'phone' => '+60123456789']);
    $linked = bringToKinabatangan($setup, $guest);
    app(AnonymizeGuest::class)($setup['kinabatanganOwner'], $linked);

    $copy = bringToKinabatangan($setup, $guest);

    expect($copy->id)->not->toBe($linked->id)
        ->and($copy->full_name)->toBe('Anna Weber')
        ->and($copy->shared_key)->toBe($guest->fresh()->shared_key)
        ->and($linked->fresh()->shared_key)->toBeNull()
        ->and($linked->fresh()->phone)->toBeNull();
});
