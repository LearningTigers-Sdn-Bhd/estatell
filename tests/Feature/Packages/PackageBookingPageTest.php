<?php

use App\Actions\Packages\CreatePackageBooking;
use App\Enums\AgeBandPricing;
use App\Enums\BookingSourceType;
use App\Enums\CompanyAccess;
use App\Enums\PermissionEnum;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Models\Bed;
use App\Models\BookingSource;
use App\Models\Company;
use App\Models\Guest;
use App\Models\PackagePrice;
use App\Models\PackageStay;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RatePlanChildPrice;
use App\Models\RatePlanPackageLeg;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Models\User;
use Database\Factories\BookingSourceFactory;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/PackageSetup.php';

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function packagePageBody(array $setup, array $overrides = []): array
{
    return [
        'rate_plan_id' => $setup['plan']->id,
        'booking_source_id' => BookingSourceFactory::directFor($setup['kinabatangan']->id)->id,
        'guest_id' => null,
        'booker' => ['full_name' => 'Tom Baker', 'phone' => '', 'email' => '', 'nationality_code' => 'GB'],
        'rooms' => [['adults' => 2]],
        'legs' => [
            ['property_id' => null, 'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-21', 'hotel_name' => 'Hotel Sixty3', 'confirmation_number' => 'H63'],
            ['property_id' => $setup['sepilok']->id, 'arrival_date' => '2026-10-21', 'departure_date' => '2026-10-23', 'room_type_id' => $setup['roomTypes']['sepilok']->id],
            ['property_id' => $setup['kinabatangan']->id, 'arrival_date' => '2026-10-23', 'departure_date' => '2026-10-25', 'room_type_id' => $setup['roomTypes']['kinabatangan']->id],
        ],
        'remarks' => ['dietary' => 'Vegetarian'],
        ...$overrides,
    ];
}

test('the page lists the packages with their itinerary and the room types of each lodge', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['manager'])
        ->get(route('reservations.package.create', $setup['kinabatangan']->code))
        ->assertInertia(fn (Assert $page) => $page->component('reservations/package')
            ->has('packages', 1)
            ->where('packages.0.fixedNights', 4)
            ->where('packages.0.legs.0.propertyId', null)
            ->where('packages.0.legs.1.propertyId', $setup['sepilok']->id)
            ->where('packages.0.legs.1.roomTypes.0.value', (string) $setup['roomTypes']['sepilok']->id)
            ->where('packages.0.legs.2.isSeller', true));
});

test('a package with a partner lodge the user cannot open is not offered', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['kinabatanganOwner'])
        ->get(route('reservations.package.create', $setup['kinabatangan']->code))
        ->assertInertia(fn (Assert $page) => $page->has('packages', 0));
});

test('the quote is the fixed package price for the rooms', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $setup['kinabatangan']->code), [
            'rate_plan_id' => $setup['plan']->id,
            'start_date' => '2026-10-20',
            'room_type_id' => $setup['roomTypes']['kinabatangan']->id,
            'rooms' => [['adults' => 2], ['adults' => 1]],
        ])
        ->assertOk()
        ->assertJson(['total' => '2100.00', 'error' => null]);
});

test('saving books the package and opens the selling reservation', function () {
    $setup = packageBookingSetup();

    $response = $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup));

    $seller = Reservation::query()->where('property_id', $setup['kinabatangan']->id)->sole();

    $response->assertRedirect(route('reservations.show', [$setup['kinabatangan']->code, $seller]))
        ->assertInertiaFlash('toast.type', 'success');

    expect(PackageStay::query()->count())->toBe(2)
        ->and($seller->booker->full_name)->toBe('Tom Baker')
        ->and($seller->packageExternalLegs()->sole()->hotel_name)->toBe('Hotel Sixty3');
});

test('a trip can be booked for a guest of another lodge, who is linked here and used again there', function () {
    $setup = packageBookingSetup();
    $ben = Guest::factory()->for($setup['sepilok'])->create(['full_name' => 'Ben Low', 'city' => 'Sandakan']);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['guest_id' => $ben->id, 'booker' => []]))
        ->assertSessionHasNoErrors();

    $here = Reservation::query()->where('property_id', $setup['kinabatangan']->id)->sole()->booker;
    $there = Reservation::query()->where('property_id', $setup['sepilok']->id)->sole()->booker;

    expect($here->id)->not->toBe($ben->id)
        ->and($here->property_id)->toBe($setup['kinabatangan']->id)
        ->and($here->city)->toBe('Sandakan')
        ->and($here->shared_key)->not->toBeNull()->toBe($ben->refresh()->shared_key)
        ->and($there->id)->toBe($ben->id)
        ->and(Guest::query()->where('full_name', 'Ben Low')->count())->toBe(2);
});

test('a trip refuses a guest of another lodge that staff may not pick, writing nothing', function (Closure $guest) {
    $setup = packageBookingSetup();
    $picked = $guest($setup);
    $guests = Guest::query()->count();

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['guest_id' => $picked->id, 'booker' => []]))
        ->assertSessionHasErrors('guest_id');

    expect(Reservation::query()->count())->toBe(0)
        ->and(Guest::query()->count())->toBe($guests);
})->with([
    'outside the group' => [fn (array $setup): Guest => Guest::factory()->create()],
    'sharing is off' => [function (array $setup): Guest {
        $setup['kinabatangan']->group->update(['share_guest_profiles' => false]);

        return Guest::factory()->for($setup['sepilok'])->create();
    }],
    'no guests.manage' => [function (array $setup): Guest {
        $setup['manager']->roles->each->revokePermissionTo(PermissionEnum::GuestsManage->value);

        return Guest::factory()->for($setup['sepilok'])->create();
    }],
]);

test('a lodge the user cannot book at shows the error on that stay', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['kinabatanganOwner'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup))
        ->assertSessionHasErrors(['legs.1' => 'You cannot book at this lodge. Ask its owner for access with Manage reservations.']);

    expect(Reservation::query()->exists())->toBeFalse();
});

test('a room cannot hold more guests than a lodge\'s room type takes', function () {
    $setup = packageBookingSetup();
    $setup['roomTypes']['sepilok']->update(['name' => 'Orang Utan', 'max_adults' => 2, 'max_children' => 1]);
    $setup['roomTypes']['kinabatangan']->update(['max_adults' => 3, 'max_children' => 2]);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, [
            'rooms' => [['adults' => 2, 'child_ages' => [8]], ['adults' => 3, 'child_ages' => [5, 10]]],
        ]))
        ->assertSessionHasErrors([
            'rooms.1.adults' => 'Orang Utan at '.$setup['sepilok']->name.' takes up to 2 adults.',
            'rooms.1.children' => 'Orang Utan at '.$setup['sepilok']->name.' takes up to 1 children.',
        ])
        ->assertSessionDoesntHaveErrors(['rooms.0.adults', 'rooms.0.children']);

    expect(Reservation::query()->exists())->toBeFalse();
});

test('an agent package is booked with the agent on the selling stay only', function () {
    $setup = packageBookingSetup();
    $agent = Company::factory()->for($setup['kinabatangan'])->create(['name' => 'Borneo Eco Tours']);
    $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save();
    $setup['plan']->companies()->attach($agent, ['at_desk' => true, 'in_portal' => false]);

    $this->actingAs($setup['manager'])
        ->get(route('reservations.package.create', $setup['kinabatangan']->code))
        ->assertInertia(fn (Assert $page) => $page->where('packages.0.access.companyAccess', 'selected')
            ->where('packages.0.access.companyIds', [$agent->id])
            ->where('companies.0.id', $agent->id));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup))
        ->assertSessionHasErrors('legs.2');

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['company_id' => $agent->id, 'collected_taxes_payer' => 'guest']))
        ->assertSessionHasNoErrors();

    $seller = Reservation::query()->where('property_id', $setup['kinabatangan']->id)->sole();
    $partner = Reservation::query()->where('property_id', $setup['sepilok']->id)->sole();

    expect($seller->company_id)->toBe($agent->id)
        ->and($seller->collected_taxes_payer?->value)->toBe('guest')
        ->and($partner->company_id)->toBeNull();
});

test('a company source needs the company', function () {
    $setup = packageBookingSetup();
    $source = BookingSourceFactory::systemFor($setup['kinabatangan']->id, BookingSourceType::Company);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['booking_source_id' => $source->id]))
        ->assertSessionHasErrors(['company_id' => 'Select the company.']);
});

test('an OTA trip saves without its booking number', function () {
    $setup = packageBookingSetup();
    $source = BookingSource::factory()->ota()->create(['property_id' => $setup['kinabatangan']->id]);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['booking_source_id' => $source->id, 'external_reference' => '']))
        ->assertSessionHasNoErrors();

    $reservation = Reservation::query()->where('property_id', $setup['kinabatangan']->id)->sole();

    expect($reservation->booking_source_id)->toBe($source->id)
        ->and($reservation->external_reference)->toBeNull();
});

test('a trip can have the Walk-in source', function () {
    $setup = packageBookingSetup();
    $source = BookingSourceFactory::systemFor($setup['kinabatangan']->id, BookingSourceType::WalkIn);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['booking_source_id' => $source->id]))
        ->assertSessionHasNoErrors();

    expect(Reservation::query()->where('property_id', $setup['kinabatangan']->id)->sole()->booking_source_id)->toBe($source->id);
});

test('a changed price needs a reason', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['override_total' => '1200']))
        ->assertSessionHasErrors('override_reason');
});

test('front desk staff without reservations.manage cannot open the page, and another lodge returns 404', function () {
    $setup = packageBookingSetup();
    $viewer = User::factory()->for($setup['kinabatangan'])->withPermissions(['reservations.view'])->create();
    $outsider = User::factory()->owner()->create();

    $this->actingAs($viewer)->get(route('reservations.package.create', $setup['kinabatangan']->code))->assertForbidden();
    $this->actingAs($outsider)->get(route('reservations.package.create', $setup['kinabatangan']->code))->assertNotFound();
});

test('the reservation page shows the package with every stay in order, linked where the user may open it', function () {
    $setup = packageBookingSetup();
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));
    $seller = $result->seller;
    $partner = $result->partners[0];

    $this->actingAs($setup['manager'])
        ->get(route('reservations.show', [$setup['kinabatangan']->code, $seller]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package.isSeller', true)
            ->has('package.stays', 3)
            ->where('package.stays.0.isThirdParty', true)
            ->where('package.stays.0.name', 'Hotel Sixty3')
            ->where('package.stays.1.reference', $partner->reference)
            ->where('package.stays.1.href', route('reservations.show', [$setup['sepilok']->code, $partner]))
            ->where('package.stays.1.arrival', '2026-10-21')
            ->where('package.stays.2.isThis', true)
            ->where('package.stays.2.href', null));

    $this->actingAs($setup['frontDesk'])
        ->get(route('reservations.show', [$setup['sepilok']->code, $partner]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package.isSeller', false)
            ->where('package.sellerReference', $seller->reference)
            ->where('package.stays.2.reference', $seller->reference)
            ->where('package.stays.2.href', null));
});

test('the package card flags live stays whose dates overlap, and not a cancelled one', function () {
    $setup = packageBookingSetup();
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));
    $seller = $result->seller;
    $show = route('reservations.show', [$setup['kinabatangan']->code, $seller]);

    $this->actingAs($setup['manager'])->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('package.stays.0.overlaps', false)
        ->where('package.stays.1.overlaps', false)
        ->where('package.stays.2.overlaps', false));

    $result->partners[0]->units()->update(['arrival_date' => '2026-10-23', 'departure_date' => '2026-10-24']);

    $this->actingAs($setup['manager'])->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('package.stays.0.overlaps', false)
        ->where('package.stays.1.overlaps', true)
        ->where('package.stays.2.overlaps', true));

    $result->partners[0]->forceFill(['status' => ReservationStatus::Cancelled])->save();

    $this->actingAs($setup['manager'])->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('package.stays.1.overlaps', false)
        ->where('package.stays.2.overlaps', false));
});

test('a reservation outside a package has no package', function () {
    $setup = packageBookingSetup();
    $reservation = Reservation::factory()->create(['property_id' => $setup['kinabatangan']->id]);
    ReservationUnit::factory()->for($reservation)->withNights()->create();

    $this->actingAs($setup['manager'])
        ->get(route('reservations.show', [$setup['kinabatangan']->code, $reservation]))
        ->assertInertia(fn (Assert $page) => $page->where('package', null));
});

test('a room type sold by the bed books one bed for each adult, and the quote counts them', function () {
    $setup = packageBookingSetup();
    $dorm = RoomType::factory()->for($setup['kinabatangan'])->create(['sell_unit' => SellUnit::Bed]);
    Bed::factory()->count(4)->create(['room_id' => Room::factory()->for($setup['kinabatangan'])->create(['room_type_id' => $dorm->id])->id]);
    $setup['plan']->roomTypes()->attach($dorm);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $dorm->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '400.00']);

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $setup['kinabatangan']->code), ['rate_plan_id' => $setup['plan']->id, 'start_date' => '2026-10-20', 'room_type_id' => $dorm->id, 'rooms' => [['adults' => 2]]])
        ->assertJson(['total' => '800.00']);

    $body = packagePageBody($setup);
    $body['legs'][2]['room_type_id'] = $dorm->id;

    $this->actingAs($setup['manager'])->post(route('reservations.package.store', $setup['kinabatangan']->code), $body)->assertSessionHasNoErrors();

    $seller = Reservation::query()->where('property_id', $setup['kinabatangan']->id)->sole();

    expect($seller->units()->count())->toBe(2)
        ->and($seller->units()->pluck('adults')->all())->toBe([1, 1]);
});

test('children are priced and booked at every lodge, and a pax tier counts every room', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $setup['roomTypes']['kinabatangan']->forceFill(['max_children' => 2])->save();
    $setup['roomTypes']['sepilok']->forceFill(['max_children' => 2])->save();
    $child = PropertyAgeGroup::factory()->create(['property_id' => $kinabatangan->id, 'label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $child->id, 'pricing' => AgeBandPricing::Fixed, 'value' => '500.00']);
    PackagePrice::query()->update(['min_pax' => 1, 'max_pax' => 2]);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'min_pax' => 3, 'max_pax' => 5, 'amount' => '650.00']);
    $rooms = [['adults' => 2, 'child_ages' => [8]], ['adults' => 1]];

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $kinabatangan->code), ['rate_plan_id' => $setup['plan']->id, 'start_date' => '2026-10-20', 'room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'rooms' => $rooms])
        ->assertJson(['total' => '2450.00', 'error' => null]);

    $this->actingAs($setup['manager'])->post(route('reservations.package.store', $kinabatangan->code), packagePageBody($setup, ['rooms' => $rooms]))->assertSessionHasNoErrors();

    $seller = Reservation::query()->where('property_id', $kinabatangan->id)->sole();
    $partner = Reservation::query()->where('property_id', $setup['sepilok']->id)->sole();

    expect((string) UnitNight::query()->whereIn('reservation_unit_id', $seller->units()->select('id'))->sum('amount'))->toBe('2450.00')
        ->and($seller->units()->orderBy('id')->get()->map(fn (ReservationUnit $unit) => [$unit->adults, $unit->children])->all())->toBe([[2, 1], [1, 0]])
        ->and($partner->units()->orderBy('id')->get()->map(fn (ReservationUnit $unit) => [$unit->adults, $unit->children])->all())->toBe([[2, 1], [1, 0]]);
});

test('a child in a dorm gets a bed of its own at the child price', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $dorm = RoomType::factory()->for($kinabatangan)->create(['sell_unit' => SellUnit::Bed, 'max_children' => 0]);
    Bed::factory()->count(4)->create(['room_id' => Room::factory()->for($kinabatangan)->create(['room_type_id' => $dorm->id])->id]);
    $setup['plan']->roomTypes()->attach($dorm);
    $child = PropertyAgeGroup::factory()->create(['property_id' => $kinabatangan->id, 'label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $child->id, 'pricing' => AgeBandPricing::Percent, 'value' => '80']);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $dorm->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '400.00']);
    $rooms = [['adults' => 1, 'child_ages' => [8]]];

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $kinabatangan->code), ['rate_plan_id' => $setup['plan']->id, 'start_date' => '2026-10-20', 'room_type_id' => $dorm->id, 'rooms' => $rooms])
        ->assertJson(['total' => '720.00']);

    $body = packagePageBody($setup, ['rooms' => $rooms]);
    $body['legs'][2]['room_type_id'] = $dorm->id;

    $this->actingAs($setup['manager'])->post(route('reservations.package.store', $kinabatangan->code), $body)->assertSessionHasNoErrors();

    $seller = Reservation::query()->where('property_id', $kinabatangan->id)->sole();
    $units = $seller->units()->orderBy('id')->get();

    expect($units->map(fn (ReservationUnit $unit) => [$unit->adults, $unit->children])->all())->toBe([[1, 0], [0, 1]])
        ->and((string) UnitNight::query()->where('reservation_unit_id', $units[1]->id)->sum('amount'))->toBe('320.00');
});

test('a free infant in a dorm shares an adult\'s bed instead of taking one', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $dorm = RoomType::factory()->for($kinabatangan)->create(['sell_unit' => SellUnit::Bed, 'max_children' => 1]);
    Bed::factory()->count(4)->create(['room_id' => Room::factory()->for($kinabatangan)->create(['room_type_id' => $dorm->id])->id]);
    $setup['plan']->roomTypes()->attach($dorm);
    $infant = PropertyAgeGroup::factory()->create(['property_id' => $kinabatangan->id, 'label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $infant->id, 'pricing' => AgeBandPricing::Free, 'value' => null]);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $dorm->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '400.00']);
    $rooms = [['adults' => 2, 'child_ages' => [2]]];

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $kinabatangan->code), ['rate_plan_id' => $setup['plan']->id, 'start_date' => '2026-10-20', 'room_type_id' => $dorm->id, 'rooms' => $rooms])
        ->assertJson(['total' => '800.00']);

    $body = packagePageBody($setup, ['rooms' => $rooms]);
    $body['legs'][2]['room_type_id'] = $dorm->id;

    $this->actingAs($setup['manager'])->post(route('reservations.package.store', $kinabatangan->code), $body)->assertSessionHasNoErrors();

    $units = Reservation::query()->where('property_id', $kinabatangan->id)->sole()->units()->orderBy('id')->get();

    expect($units->map(fn (ReservationUnit $unit) => [$unit->adults, $unit->children])->all())->toBe([[1, 1], [1, 0]]);
});

test('each room can take its own room type at a lodge, priced at the tier of the whole party', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $deluxe = RoomType::factory()->for($kinabatangan)->create(['name' => 'Gajah Chalet', 'max_adults' => 3, 'max_children' => 2]);
    Room::factory()->for($kinabatangan)->create(['room_type_id' => $deluxe->id]);
    $setup['plan']->roomTypes()->attach($deluxe);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $deluxe->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '790.00']);
    $standard = $setup['roomTypes']['kinabatangan'];
    $setup['roomTypes']['sepilok']->update(['max_adults' => 3]);
    $rooms = [['adults' => 2], ['adults' => 3, 'room_types' => ['2' => $deluxe->id]]];

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $kinabatangan->code), ['rate_plan_id' => $setup['plan']->id, 'start_date' => '2026-10-20', 'room_type_id' => $standard->id, 'rooms' => [['adults' => 2], ['adults' => 3, 'room_type_id' => $deluxe->id]]])
        ->assertJson(['total' => '3770.00']);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $kinabatangan->code), packagePageBody($setup, ['rooms' => $rooms]))
        ->assertSessionHasNoErrors();

    $units = Reservation::query()->where('property_id', $kinabatangan->id)->sole()->units()->orderBy('id')->get();

    expect($units->map(fn (ReservationUnit $unit) => [$unit->room_type_id, $unit->adults])->all())->toBe([[$standard->id, 2], [$deluxe->id, 3]])
        ->and((string) UnitNight::query()->whereIn('reservation_unit_id', $units->pluck('id'))->sum('amount'))->toBe('3770.00');
});

test('a room\'s own room type must belong to the lodge and hold its guests', function () {
    $setup = packageBookingSetup();
    $small = RoomType::factory()->for($setup['kinabatangan'])->create(['name' => 'Orang Utan', 'max_adults' => 2]);
    $elsewhere = RoomType::factory()->create();

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['kinabatangan']->code), packagePageBody($setup, ['rooms' => [['adults' => 2], ['adults' => 3, 'room_types' => ['2' => $small->id, '1' => $elsewhere->id]]]]))
        ->assertSessionHasErrors(['rooms.1.adults', 'rooms.1.room_types.1']);
});

test('the quote breaks the price down by room, with the pax tier it was read from', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $plan = $setup['plan'];
    $plan->forceFill(['single_supplement' => '100.00'])->save();
    $child = PropertyAgeGroup::factory()->create(['property_id' => $kinabatangan->id, 'label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $plan->id, 'property_age_group_id' => $child->id, 'pricing' => AgeBandPricing::Fixed, 'value' => '350.00']);
    PackagePrice::query()->where('rate_plan_id', $plan->id)->update(['min_pax' => 3, 'max_pax' => 5]);
    $setup['roomTypes']['kinabatangan']->update(['max_children' => 2]);

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $kinabatangan->code), [
            'rate_plan_id' => $plan->id,
            'start_date' => '2026-10-20',
            'room_type_id' => $setup['roomTypes']['kinabatangan']->id,
            'rooms' => [['adults' => 2, 'child_ages' => [8]], ['adults' => 1]],
        ])
        ->assertOk()
        ->assertJson([
            'total' => '2550.00',
            'error' => null,
            'payingPax' => 4,
            'minPax' => 3,
            'maxPax' => 5,
            'rooms' => [
                ['adults' => 2, 'children' => 1, 'total' => '1750.00', 'parts' => [
                    ['label' => 'Adults', 'quantity' => 2, 'unitAmount' => '700.00', 'amount' => '1400.00'],
                    ['label' => 'Child', 'quantity' => 1, 'amount' => '350.00'],
                ]],
                ['adults' => 1, 'children' => 0, 'total' => '800.00', 'parts' => [
                    ['label' => 'Adult', 'amount' => '700.00'],
                    ['label' => 'Single supplement', 'amount' => '100.00'],
                ]],
            ],
        ]);
});

test('another lodge\'s package open to every company is offered, priced and sold at its own lodge', function () {
    $setup = packageBookingSetup();
    $agentsOnly = RatePlan::factory()->for($setup['kinabatangan'])->package(nights: 2)->create(['name' => 'Agents only', 'company_access' => CompanyAccess::Selected]);
    RatePlanPackageLeg::factory()->for($agentsOnly)->create(['leg_order' => 1]);

    $this->actingAs($setup['manager'])
        ->get(route('reservations.package.create', $setup['sepilok']->code))
        ->assertInertia(fn (Assert $page) => $page
            ->has('packages', 1)
            ->where('packages.0.id', $setup['plan']->id)
            ->where('packages.0.lodgeCode', $setup['kinabatangan']->code)
            ->where('packages.0.legs.2.propertyId', $setup['kinabatangan']->id)
            ->where('packages.0.legs.2.isSeller', true));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['sepilok']->code), packagePageBody($setup, [
            'booking_source_id' => BookingSourceFactory::directFor($setup['sepilok']->id)->id,
        ]))
        ->assertSessionHasNoErrors();

    $lead = Reservation::query()->where('property_id', $setup['sepilok']->id)->sole();
    $seller = Reservation::query()->where('property_id', $setup['kinabatangan']->id)->sole();

    expect($lead->booker->full_name)->toBe('Tom Baker')
        ->and((string) UnitNight::query()->whereIn('reservation_unit_id', $seller->units()->pluck('id'))->sum('amount'))->toBe('1400.00')
        ->and((string) UnitNight::query()->whereIn('reservation_unit_id', $lead->units()->pluck('id'))->sum('amount'))->toBe('0.00');
});

test('an agent package of another lodge is offered to its agent and sold at its own lodge', function () {
    $setup = packageBookingSetup();
    $agent = Company::factory()->for($setup['sepilok'])->create(['name' => 'Borneo Eco Tours']);
    $record = Company::factory()->for($setup['kinabatangan'])->create(['name' => 'Borneo Eco Tours']);
    $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save();
    $setup['plan']->companies()->attach($record, ['at_desk' => true, 'in_portal' => false]);
    $page = fn () => $this->actingAs($setup['manager'])->get(route('reservations.package.create', $setup['sepilok']->code));
    $book = fn (?int $companyId) => $this->actingAs($setup['manager'])->post(route('reservations.package.store', $setup['sepilok']->code), packagePageBody($setup, [
        'booking_source_id' => BookingSourceFactory::directFor($setup['sepilok']->id)->id,
        'company_id' => $companyId,
    ]));

    $page()->assertInertia(fn ($inertia) => $inertia->has('packages', 1)->where('packages.0.access.companyIds', [$agent->id]));

    $before = Reservation::query()->count();
    $book(null)->assertSessionHasErrors();
    expect(Reservation::query()->count())->toBe($before);

    $book($agent->id)->assertSessionHasNoErrors();
    expect(Reservation::query()->count())->toBe($before + 2);

    $setup['plan']->companies()->detach();
    $page()->assertInertia(fn ($inertia) => $inertia->has('packages', 0));
});

test('a user who cannot book at the package\'s lodge is not offered its packages', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['sepilokOwner'])
        ->get(route('reservations.package.create', $setup['sepilok']->code))
        ->assertInertia(fn (Assert $page) => $page->has('packages', 0));
});
