<?php

use App\Actions\Guests\AddGuestNote;
use App\Actions\Guests\AnonymizeGuest;
use App\Actions\Guests\BringGuestToProperty;
use App\Actions\Guests\BulkUpdateGuests;
use App\Actions\Guests\LinkGuests;
use App\Actions\Guests\MergeGuests;
use App\Actions\Guests\SetVip;
use App\Actions\Guests\UnlinkGuest;
use App\Enums\GuestBulkAction;
use App\Enums\PermissionEnum;
use App\Enums\UnitStatus;
use App\Models\Guest;
use App\Models\GuestNote;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\UnitGuest;
use App\Models\User;
use App\Services\Guests\GuestNotes;
use App\Services\Guests\GuestStayHistory;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/GroupSetup.php';

/**
 * Anna at Sepilok (`here`) and her linked guest at Kinabatangan (`there`).
 *
 * @return array<string, mixed>
 */
function linkedAnnas(): array
{
    $setup = groupSetup();
    $here = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber', 'phone' => '+60123456789']);
    $there = app(BringGuestToProperty::class)($setup['manager'], $here, $setup['kinabatangan']);

    return [...$setup, 'here' => $here->refresh(), 'there' => $there];
}

function annaStay(Guest $guest, string $arrival, string $departure, UnitStatus $status = UnitStatus::CheckedOut): ReservationUnit
{
    $unit = ReservationUnit::factory()->create([
        'reservation_id' => Reservation::factory()->create(['property_id' => $guest->property_id])->id,
        'room_type_id' => (RoomType::query()->where('property_id', $guest->property_id)->first() ?? RoomType::factory()->create(['property_id' => $guest->property_id, 'name' => 'River Chalet']))->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'status' => $status,
        'checked_in_at' => $status === UnitStatus::Confirmed ? null : now()->subDay(),
        'checked_out_at' => $status === UnitStatus::CheckedOut ? now() : null,
    ]);
    UnitGuest::factory()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $guest->id, 'is_primary' => true]);

    return $unit;
}

/**
 * @return list<string>
 */
function noteBodies(Guest $guest): array
{
    return app(GuestNotes::class)->of($guest->fresh())->pluck('body')->all();
}

test('a shared note shows at the other property with its property, and a private one does not', function () {
    $setup = linkedAnnas();
    $url = route('guests.notes.store', [$setup['sepilok']->code, $setup['here']]);

    $this->actingAs($setup['frontDesk'])->post($url, ['body' => 'Allergic to peanuts', 'is_shared' => '1'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Note added and shared.');
    $this->post($url, ['body' => 'Argued about the bill'])->assertInertiaFlash('toast.message', 'Note added.');

    $this->get(route('guests.notes.index', [$setup['sepilok']->code, $setup['here']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('notes', 2)
            ->where('notes.0.isShared', false)
            ->where('notes.1.isShared', true)
            ->where('notes.1.propertyName', null));

    $viewer = User::factory()->for($setup['kinabatangan'])->withPermissions([PermissionEnum::GuestsView])->create();
    $this->actingAs($viewer)->get(route('guests.notes.index', [$setup['kinabatangan']->code, $setup['there']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('notes', 1)
            ->where('notes.0.body', 'Allergic to peanuts')
            ->where('notes.0.authorName', 'Farid')
            ->where('notes.0.propertyName', 'Tanini Sepilok'));
});

test('a note is not shared when there is no linked guest to share it with', function (string $case) {
    $setup = linkedAnnas();

    match ($case) {
        'not linked' => app(UnlinkGuest::class)($setup['manager'], $setup['here']),
        'sharing off' => $setup['sepilok']->group->update(['share_guest_profiles' => false]),
    };

    $note = app(AddGuestNote::class)($setup['manager'], $setup['here']->fresh(), 'Allergic to peanuts', share: true);

    expect($note->fresh()->is_shared)->toBeFalse();
})->with(['not linked', 'sharing off']);

test('shared notes and stays stop showing when the link ends', function (string $case) {
    $setup = linkedAnnas();
    app(AddGuestNote::class)($setup['manager'], $setup['here'], 'Allergic to peanuts', share: true);
    annaStay($setup['here'], '2026-10-05', '2026-10-07');
    $stays = fn (): int => app(GuestStayHistory::class)->atOtherProperties($setup['there']->fresh())->count();

    expect(noteBodies($setup['there']))->toBe(['Allergic to peanuts'])->and($stays())->toBe(1);

    match ($case) {
        'unlinked' => app(UnlinkGuest::class)($setup['manager'], $setup['here']),
        'sharing off' => $setup['sepilok']->group->update(['share_guest_profiles' => false]),
        'archived' => app(AnonymizeGuest::class)($setup['sepilokOwner'], $setup['here']),
    };

    expect(noteBodies($setup['there']))->toBe([])->and($stays())->toBe(0)
        ->and(GuestNote::query()->count())->toBe($case === 'archived' ? 0 : 1);
})->with(['unlinked', 'sharing off', 'archived']);

test('a merge keeps a shared note visible at the other property', function () {
    $setup = linkedAnnas();
    app(AddGuestNote::class)($setup['manager'], $setup['here'], 'Allergic to peanuts', share: true);
    $kept = Guest::factory()->for($setup['sepilok'])->create();

    app(MergeGuests::class)($setup['sepilokOwner'], $kept, $setup['here']);

    expect(noteBodies($setup['there']))->toBe(['Allergic to peanuts']);
});

test('the VIP mark goes on and off at every linked property, with a log entry for each', function () {
    $setup = linkedAnnas();

    $this->actingAs($setup['frontDesk'])->post(route('guests.vip.store', [$setup['sepilok']->code, $setup['here']]));

    expect($setup['there']->refresh()->is_vip)->toBeTrue();
    $log = Activity::query()->where('event', 'guest.vip_set')->where('subject_id', $setup['there']->id)->sole();
    expect($log->properties->all())->toBe(['property_id' => $setup['kinabatangan']->id, 'from_property_id' => $setup['sepilok']->id]);

    app(BulkUpdateGuests::class)($setup['kinabatanganOwner'], collect([$setup['there']]), GuestBulkAction::UnmarkVip);

    expect($setup['here']->refresh()->is_vip)->toBeFalse()
        ->and($setup['there']->refresh()->is_vip)->toBeFalse();
});

test('the VIP mark stays at one property while sharing is off', function () {
    $setup = linkedAnnas();
    $setup['sepilok']->group->update(['share_guest_profiles' => false]);

    app(SetVip::class)($setup['manager'], $setup['here'], true);

    expect($setup['here']->refresh()->is_vip)->toBeTrue()
        ->and($setup['there']->refresh()->is_vip)->toBeFalse();
});

test('linking with a VIP makes this guest a VIP too', function () {
    $setup = groupSetup();
    $here = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Anna Weber']);
    $there = Guest::factory()->for($setup['kinabatangan'])->vip()->create($here->only(['full_name', 'phone', 'email', 'nationality_code', 'country_code']));

    expect(app(LinkGuests::class)($setup['manager'], $here, $there->id, []))->toBeTrue()
        ->and($here->refresh()->is_vip)->toBeTrue()
        ->and($there->refresh()->is_vip)->toBeTrue();
});

test('a merge with a VIP makes the linked guest a VIP', function () {
    $setup = linkedAnnas();
    $merged = Guest::factory()->for($setup['sepilok'])->vip()->create();

    app(MergeGuests::class)($setup['sepilokOwner'], $setup['here'], $merged);

    expect($setup['there']->refresh()->is_vip)->toBeTrue();
});

test('the Stays tab lists the stays at other properties apart from its own figures', function () {
    $setup = linkedAnnas();
    annaStay($setup['here'], '2026-10-05', '2026-10-07');
    annaStay($setup['there'], '2026-10-07', '2026-10-10');
    annaStay($setup['there'], '2026-11-01', '2026-11-03', UnitStatus::Confirmed);
    annaStay(Guest::factory()->for($setup['kinabatangan'])->create(['full_name' => 'Anna Weber']), '2026-10-01', '2026-10-02');

    $this->actingAs($setup['frontDesk'])->get(route('guests.stays.index', [$setup['sepilok']->code, $setup['here']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('stays', 1)
            ->where('staySummary.stays', 1)
            ->where('staySummary.nights', 2)
            ->has('linkedStays', 1)
            ->where('linkedStays.0.propertyName', 'Tanini Kinabatangan')
            ->where('linkedStays.0.arrival', '2026-10-07')
            ->where('linkedStays.0.roomType', 'River Chalet')
            ->where('linkedStays.0.nights', 3)
            ->missing('linkedStays.0.spend')
            ->missing('linkedStays.0.reservationId'));
});
