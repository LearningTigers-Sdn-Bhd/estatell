<?php

use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Guests\BringGuestToProperty;
use App\Actions\Guests\UpdateGuest;
use App\Enums\PermissionEnum;
use App\Models\Event;
use App\Models\Facility;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Property;
use App\Models\PropertyGroup;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Tax;
use App\Models\UnitGuest;
use App\Models\User;
use App\Services\Guests\GroupGuests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../Support/GroupSetup.php';
require_once __DIR__.'/../Support/BookingSetup.php';
require_once __DIR__.'/../Support/EventSetup.php';

/**
 * Puts the property in the group "Tanini" with a second property, Tanini Kinabatangan, that has the guest Anna Weber.
 *
 * @return array{kinabatangan: Property, anna: Guest}
 */
function kinabatanganGuest(Property $property): array
{
    $group = PropertyGroup::factory()->create(['name' => 'Tanini']);
    $property->forceFill(['property_group_id' => $group->id, 'name' => 'Tanini Sepilok'])->save();
    $kinabatangan = Property::factory()->create(['property_group_id' => $group->id, 'name' => 'Tanini Kinabatangan']);
    $anna = Guest::factory()->for($kinabatangan)->create(['full_name' => 'Anna Weber', 'phone' => '+60123456789', 'nationality_code' => 'DE', 'city' => 'Berlin']);
    GuestIdentityDocument::factory()->for($anna)->passport()->create(['number' => 'C01X00T47']);

    return ['kinabatangan' => $kinabatangan, 'anna' => $anna];
}

function groupSearch(User $user, Property $property, string $text = 'anna', bool $group = true): TestResponse
{
    return test()->actingAs($user)->getJson(route('guests.search', [$property->code, 'q' => $text, ...($group ? ['group' => 1] : [])]))->assertOk();
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $guest
 * @return array<string, mixed>
 */
function groupBookingBody(array $setup, array $guest): array
{
    return [
        'booking_source_id' => $setup['phone']->id,
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-22',
        'guests' => [['stays_in' => 0, ...$guest]],
        'billing_mode' => 'master_pays',
        'lines' => [['room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id, 'adults' => 2, 'child_ages' => []]],
    ];
}

test('front desk finds a guest of another property after its own, with its VIP mark and the blacklist of that property', function () {
    $setup = groupSetup();
    Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Annabel Zimmer']);
    Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber', 'is_vip' => true, 'blacklisted_at' => now(), 'blacklist_reason' => 'Damaged the boat']);

    groupSearch($setup['frontDesk'], $setup['sepilok'])
        ->assertJsonCount(2, 'guests')
        ->assertJsonPath('guests.0.fullName', 'Annabel Zimmer')
        ->assertJsonPath('guests.0.propertyName', null)
        ->assertJsonPath('guests.1.fullName', 'Anna Weber')
        ->assertJsonPath('guests.1.propertyName', 'Tanini Kinabatangan')
        ->assertJsonPath('guests.1.alsoUpdates', ['Tanini Kinabatangan'])
        ->assertJsonPath('guests.1.blacklistedAt', [['propertyName' => 'Tanini Kinabatangan', 'reason' => 'Damaged the boat']])
        ->assertJsonPath('guests.1.isBlacklisted', false)
        ->assertJsonPath('guests.1.isVip', true);
});

test('the search stays at the property without the group flag or without guests.manage', function () {
    $setup = groupSetup();
    Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber']);
    $viewer = User::factory()->for($setup['sepilok'])->withPermissions([PermissionEnum::GuestsView])->create();

    groupSearch($setup['frontDesk'], $setup['sepilok'], group: false)->assertJsonCount(0, 'guests');
    groupSearch($viewer, $setup['sepilok'])->assertJsonCount(0, 'guests');
});

test('no guest is found at a property that does not share guests with this one', function () {
    $setup = groupSetup();
    Guest::factory()->create(['full_name' => 'Anna Weber']);
    $other = Property::factory()->create(['property_group_id' => PropertyGroup::factory()->create()->id]);
    Guest::factory()->for($other)->create(['full_name' => 'Anna Weber']);

    groupSearch($setup['frontDesk'], $setup['sepilok'])->assertJsonCount(0, 'guests');

    Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber']);
    groupSearch($setup['frontDesk'], $setup['sepilok'])->assertJsonCount(1, 'guests');

    $setup['sepilok']->group->update(['share_guest_profiles' => false]);
    groupSearch($setup['frontDesk'], $setup['sepilok'])->assertJsonCount(0, 'guests');
});

test('merged and archived guests of another property are not found', function () {
    $setup = groupSetup();
    $kept = Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Ben Low']);
    Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber', 'merged_into_id' => $kept->id]);
    Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber', 'anonymized_at' => now()]);

    groupSearch($setup['frontDesk'], $setup['sepilok'])->assertJsonCount(0, 'guests');
});

test('a linked person is listed once, and their own guest here comes with the blacklist of the others', function () {
    $setup = groupSetup();
    $danum = Property::factory()->create(['property_group_id' => $setup['sepilok']->property_group_id, 'name' => 'Tanini Danum']);
    $anna = Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber']);
    $bring = app(BringGuestToProperty::class);
    $bring($setup['manager'], $anna, $danum);

    groupSearch($setup['frontDesk'], $setup['sepilok'])
        ->assertJsonCount(1, 'guests')
        ->assertJsonPath('guests.0.id', $anna->id)
        ->assertJsonPath('guests.0.alsoUpdates', ['Tanini Danum', 'Tanini Kinabatangan']);

    $here = $bring($setup['manager'], $anna->refresh(), $setup['sepilok']);
    $anna->forceFill(['blacklisted_at' => now(), 'blacklist_reason' => 'Damaged the boat'])->save();

    groupSearch($setup['frontDesk'], $setup['sepilok'])
        ->assertJsonCount(1, 'guests')
        ->assertJsonPath('guests.0.id', $here->id)
        ->assertJsonPath('guests.0.propertyName', null)
        ->assertJsonPath('guests.0.isBlacklisted', false)
        ->assertJsonPath('guests.0.blacklistedAt', [['propertyName' => 'Tanini Kinabatangan', 'reason' => 'Damaged the boat']]);

    app(AnonymizeGuest::class)($setup['sepilokOwner'], $here);

    groupSearch($setup['frontDesk'], $setup['sepilok'])
        ->assertJsonCount(1, 'guests')
        ->assertJsonPath('guests.0.propertyName', 'Tanini Kinabatangan');
});

test('the duplicate check names the other properties that blacklisted the guest, with guests.manage only', function () {
    $setup = groupSetup();
    $here = Guest::factory()->for($setup['sepilok'])->create(['phone' => '+60123456789']);
    app(BringGuestToProperty::class)($setup['manager'], $here, $setup['kinabatangan'])->forceFill(['blacklisted_at' => now(), 'blacklist_reason' => 'No-show'])->save();
    $viewer = User::factory()->for($setup['sepilok'])->withPermissions([PermissionEnum::GuestsView])->create();
    $matches = fn (User $user): TestResponse => $this->actingAs($user)->postJson(route('guests.matches', $setup['sepilok']->code), ['phone' => '+60123456789']);

    $matches($setup['frontDesk'])->assertJsonPath('matches.0.blacklistedAt', [['propertyName' => 'Tanini Kinabatangan', 'reason' => 'No-show']]);
    $matches($viewer)->assertJsonPath('matches.0.blacklistedAt', []);
});

test('the group search runs the same number of queries for one guest and for many', function () {
    $setup = groupSetup();
    $count = function () use ($setup): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        groupSearch($setup['frontDesk'], $setup['sepilok']);

        return count(DB::getQueryLog());
    };
    $add = fn () => Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber', 'blacklisted_at' => now(), 'blacklist_reason' => 'No-show']);

    $add();
    $count();
    $one = $count();
    $add();
    $add();

    expect($count())->toBe($one);
});

test('booking a guest of another property adds a linked copy here, and later edits reach both', function () {
    $setup = bookingSetup();
    ['anna' => $anna] = kinabatanganGuest($setup['property']);

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), groupBookingBody($setup, ['guest_id' => $anna->id]))
        ->assertSessionHasNoErrors();

    $here = Reservation::query()->sole()->booker;
    expect($here->property_id)->toBe($setup['property']->id)
        ->and($here->full_name)->toBe('Anna Weber')
        ->and($here->shared_key)->not->toBeNull()->toBe($anna->refresh()->shared_key)
        ->and($here->documents()->sole()->number)->toBe('C01X00T47')
        ->and(UnitGuest::query()->sole()->guest_id)->toBe($here->id);

    app(UpdateGuest::class)($setup['user'], $here, ['city' => 'Hamburg']);
    expect($anna->refresh()->city)->toBe('Hamburg');
});

test('a change typed for a picked guest is saved at both properties', function () {
    $setup = bookingSetup();
    ['anna' => $anna] = kinabatanganGuest($setup['property']);

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), groupBookingBody($setup, ['guest_id' => $anna->id, 'update_profile' => true, 'full_name' => 'Anna Weber', 'nationality_code' => 'DE', 'city' => 'Hamburg']))
        ->assertSessionHasNoErrors();

    expect(Reservation::query()->sole()->booker->city)->toBe('Hamburg')
        ->and($anna->refresh()->city)->toBe('Hamburg');
});

test('a booking uses the guest that is already linked here', function () {
    $setup = bookingSetup();
    ['anna' => $anna] = kinabatanganGuest($setup['property']);
    $here = app(BringGuestToProperty::class)($setup['user'], $anna, $setup['property']);

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), groupBookingBody($setup, ['guest_id' => $anna->id]))
        ->assertSessionHasNoErrors();

    expect(Reservation::query()->sole()->booker_guest_id)->toBe($here->id);
});

test('a refused booking adds no guest here and links nothing', function () {
    $setup = bookingSetup();
    ['anna' => $anna] = kinabatanganGuest($setup['property']);
    $guests = Guest::query()->count();

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), groupBookingBody($setup, ['guest_id' => $anna->id, 'stays_in' => 5]))
        ->assertSessionHasErrors();

    expect(Guest::query()->count())->toBe($guests)
        ->and($anna->refresh()->shared_key)->toBeNull();
});

test('a guest of another property without a nationality needs one', function () {
    $setup = bookingSetup();
    ['anna' => $anna] = kinabatanganGuest($setup['property']);
    $anna->update(['nationality_code' => null]);

    $this->actingAs($setup['user'])
        ->post(route('reservations.store', $setup['property']->code), groupBookingBody($setup, ['guest_id' => $anna->id]))
        ->assertSessionHasErrors(['guests.0.nationality_code' => 'This guest has no nationality. Pick one.']);
});

test('no form takes a guest of another property without sharing or without guests.manage', function (string $case, string $form) {
    $setup = $form === 'event' ? eventSetup() : bookingSetup();
    $property = $setup['property'];
    $user = $setup['owner'] ?? $setup['user'];
    ['anna' => $anna] = kinabatanganGuest($property);
    $guests = Guest::query()->count();

    if ($case === 'sharing off') {
        $property->group->update(['share_guest_profiles' => false]);
    } else {
        $user = User::factory()->for($property)->withPermissions([PermissionEnum::GuestsView, PermissionEnum::ReservationsView, PermissionEnum::ReservationsManage, PermissionEnum::EventsView, PermissionEnum::EventsManage])->create();
    }

    $this->actingAs($user);

    if ($form === 'booking') {
        $response = $this->post(route('reservations.store', $property->code), groupBookingBody($setup, ['guest_id' => $anna->id]));
    } elseif ($form === 'event') {
        $response = $this->post(route('events.store', $property->code), ['name' => 'Lunch', 'payer_type' => 'guest', 'guest' => ['guest_id' => $anna->id], 'starts_on' => '2026-10-14', 'ends_on' => '2026-10-14', 'status' => 'confirmed']);
    } else {
        $unit = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $property->id]))->withNights()->create(['room_type_id' => $setup['roomType']->id]);
        $response = $this->post(route('reservations.units.guests.store', ['property' => $property->code, 'reservation' => $unit->reservation_id, 'unit' => $unit->id]), ['guest_id' => $anna->id]);
    }

    $response->assertSessionHasErrors();
    expect(Guest::query()->where('full_name', 'Anna Weber')->count())->toBe(1)
        ->and($anna->refresh()->shared_key)->toBeNull();
})->with(['sharing off', 'no guests.manage'])->with(['booking', 'reservation', 'event']);

test('the Guests tab adds a guest of another property to a unit', function () {
    $setup = bookingSetup();
    ['anna' => $anna] = kinabatanganGuest($setup['property']);
    $unit = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $setup['property']->id]))->withNights()->create(['room_type_id' => $setup['roomType']->id]);

    $this->actingAs($setup['user'])
        ->post(route('reservations.units.guests.store', ['property' => $setup['property']->code, 'reservation' => $unit->reservation_id, 'unit' => $unit->id]), ['guest_id' => $anna->id])
        ->assertSessionHasNoErrors();

    $here = UnitGuest::query()->sole()->guest;
    expect($here->property_id)->toBe($setup['property']->id)
        ->and($here->shared_key)->toBe($anna->refresh()->shared_key);
});

test('an ID typed for a picked guest is added beside the ID on file at both properties', function (string $typed, array $numbers) {
    $setup = bookingSetup();
    ['anna' => $anna] = kinabatanganGuest($setup['property']);
    $unit = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $setup['property']->id]))->withNights()->create(['room_type_id' => $setup['roomType']->id]);

    $this->actingAs($setup['user'])
        ->post(route('reservations.units.guests.store', ['property' => $setup['property']->code, 'reservation' => $unit->reservation_id, 'unit' => $unit->id]), [
            'guest_id' => $anna->id, 'update_profile' => true, 'full_name' => 'Anna Weber', 'identity_type' => 'passport', 'identity_number' => $typed, 'identity_country_code' => 'DE',
        ])
        ->assertSessionHasNoErrors();

    $here = UnitGuest::query()->sole()->guest;
    expect($here->documents()->orderBy('id')->get()->pluck('number')->all())->toBe($numbers)
        ->and($anna->documents()->orderBy('id')->get()->pluck('number')->all())->toBe($numbers);
})->with([
    'another number' => ['B2222222', ['C01X00T47', 'B2222222']],
    'the same number' => ['C01X00T47', ['C01X00T47']],
]);

test('an event is quoted and saved for a guest of another property', function () {
    ['property' => $property, 'owner' => $owner] = eventSetup();
    ['anna' => $anna] = kinabatanganGuest($property);
    $hall = Facility::factory()->create(['property_id' => $property->id]);
    Tax::factory()->for($property)->create(['rate' => '10.00', 'is_inclusive' => false, 'foreign_guests_only' => true])
        ->applicableTransactionCodes()->attach($hall->chargeItem->transaction_code_id);

    $this->actingAs($owner)->postJson(route('events.quote', $property->code), [
        'payer_guest_id' => $anna->id,
        'starts_on' => '2026-10-20', 'ends_on' => '2026-10-20', 'status' => 'confirmed',
        'bookings' => [['facility_id' => $hall->id, 'booking_date' => '2026-10-20', 'starts_at' => '09:00', 'ends_at' => '12:00', 'quantity' => 1, 'unit_amount' => '1000.00']],
    ])->assertOk()->assertJsonPath('tax', '100.00');

    $this->post(route('events.store', $property->code), ['name' => 'Lunch', 'payer_type' => 'guest', 'guest' => ['guest_id' => $anna->id, 'update_profile' => false], 'starts_on' => '2026-10-14', 'ends_on' => '2026-10-14', 'status' => 'confirmed'])
        ->assertSessionHasNoErrors();

    $payer = Event::query()->sole()->payerGuest;
    expect($payer->property_id)->toBe($property->id)
        ->and($payer->shared_key)->toBe($anna->refresh()->shared_key);
});

test('a guest is found again when the guest that was kept here is archived', function () {
    $setup = groupSetup();
    $anna = Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber', 'shared_key' => fake()->uuid()]);
    $kept = Guest::factory()->for($setup['sepilok'])->create();
    Guest::factory()->for($setup['sepilok'])->create(['shared_key' => $anna->shared_key, 'merged_into_id' => $kept->id]);
    $found = fn (): int => app(GroupGuests::class)->lookup($setup['sepilok'], 'anna')->count();

    expect($found())->toBe(0);

    $kept->forceFill(['anonymized_at' => now()])->save();

    expect($found())->toBe(1);
});

test('the guest search sends the phone with spaces for the list', function (?string $phone, ?string $label) {
    $property = Property::factory()->create();
    Guest::factory()->for($property)->create(['full_name' => 'Anna Adams', 'phone' => $phone]);
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::GuestsView])->create();

    $guest = groupSearch($staff, $property, group: false)->json('guests.0');

    expect($guest['phone'])->toBe($phone)->and($guest['phoneLabel'])->toBe($label);
})->with([
    'Malaysia' => ['+60123456789', '+60 12-345 6789'],
    'Germany' => ['+4915112345678', '+49 1511 2345678'],
    'a number that cannot be read' => ['12', '12'],
    'no phone' => [null, null],
]);
