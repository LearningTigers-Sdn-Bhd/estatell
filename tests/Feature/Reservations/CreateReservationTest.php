<?php

use App\Actions\Reservations\AddUnit;
use App\Actions\Reservations\CreateReservation;
use App\Actions\Reservations\ReservationResult;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BillingMode;
use App\Enums\BookingSourceType;
use App\Enums\CollectedTaxesPayer;
use App\Enums\PermissionEnum;
use App\Enums\SystemTransactionCode;
use App\Models\Bed;
use App\Models\BookingSource;
use App\Models\ChargeItem;
use App\Models\Company;
use App\Models\Guest;
use App\Models\PackagePrice;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitAddOn;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * A property with a PerRoom plan on a room type with `$rooms` rooms and a PerBed plan on a dorm with `$beds` beds,
 * both priced from the returned arrival date (30 days from now) for 8 nights.
 *
 * @return array{property: Property, user: User, guest: Guest, plan: RatePlan, roomType: RoomType, bedPlan: RatePlan, dorm: RoomType, arrival: CarbonImmutable}
 */
function createSetup(int $rooms = 2, int $beds = 3): array
{
    $property = Property::factory()->create();
    PropertySetting::factory()->for($property)->create();
    $plan = RatePlan::factory()->for($property)->create();
    $roomType = RoomType::factory()->for($property)->create();
    Room::factory()->count($rooms)->for($property)->create(['room_type_id' => $roomType->id]);
    $plan->roomTypes()->attach($roomType);

    $bedPlan = RatePlan::factory()->perBed()->for($property)->create();
    $dorm = RoomType::factory()->bed()->for($property)->create();
    $dormRoom = Room::factory()->for($property)->create(['room_type_id' => $dorm->id]);
    Bed::factory()->count($beds)->create(['room_id' => $dormRoom->id]);
    $bedPlan->roomTypes()->attach($dorm);

    $arrival = CarbonImmutable::now()->addDays(30)->startOfDay();

    for ($night = 0; $night < 8; $night++) {
        $date = $arrival->addDays($night)->toDateString();
        Rate::factory()->create(['rate_plan_id' => $plan->id, 'room_type_id' => $roomType->id, 'date' => $date, 'amount' => '100.00']);
        Rate::factory()->create(['rate_plan_id' => $bedPlan->id, 'room_type_id' => $dorm->id, 'date' => $date, 'amount' => '40.00']);
    }

    return [
        'property' => $property,
        'user' => User::factory()->for($property)->create(),
        'guest' => Guest::factory()->create(['property_id' => $property->id]),
        'plan' => $plan,
        'roomType' => $roomType,
        'bedPlan' => $bedPlan,
        'dorm' => $dorm,
        'arrival' => $arrival,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function roomLine(array $setup, int $nights = 2, array $overrides = []): array
{
    return [
        'roomTypeId' => $setup['roomType']->id,
        'ratePlanId' => $setup['plan']->id,
        'arrivalDate' => $setup['arrival']->toDateString(),
        'departureDate' => $setup['arrival']->addDays($nights)->toDateString(),
        'adults' => 2,
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function bedLine(array $setup, int $beds, int $nights = 2, array $overrides = []): array
{
    return roomLine($setup, $nights, ['roomTypeId' => $setup['dorm']->id, 'ratePlanId' => $setup['bedPlan']->id, 'adults' => 1, 'beds' => $beds, ...$overrides]);
}

/**
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $overrides
 */
function createReservation(array $setup, array $lines, array $overrides = [], bool $fromChannel = false): ReservationResult
{
    return app(CreateReservation::class)($setup['user'], $setup['property'], NewReservationData::from([
        'bookerGuestId' => $setup['guest']->id,
        'bookingSource' => BookingSourceFactory::directFor($setup['property']->id),
        'units' => $lines,
        ...$overrides,
    ]), $fromChannel);
}

function expectNothingCreated(): void
{
    expect(Reservation::query()->count())->toBe(0)
        ->and(ReservationUnit::query()->count())->toBe(0)
        ->and(UnitNight::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0)
        ->and(DB::table('document_sequences')->where('last_number', '>', 0)->count())->toBe(0);
}

test('the credit check counts the tax on the stay, not only the room', function () {
    $setup = createSetup();
    $room = TransactionCode::factory()->for($setup['property'])->system(SystemTransactionCode::RoomRevenue)->create();
    $tax = Tax::factory()->for($setup['property'])->create(['rate' => '10.00', 'is_inclusive' => false, 'foreign_guests_only' => false]);
    $tax->applicableTransactionCodes()->attach($room);
    $company = Company::factory()->for($setup['property'])->create(['credit_limit' => '210.00']);

    $refused = createReservation($setup, [roomLine($setup)], ['companyId' => $company->id]);

    expect($refused->refusal)->toBe(ReservationResult::REFUSAL_CREDIT_LIMIT_EXCEEDED);
    expectNothingCreated();

    $company->update(['credit_limit' => '220.00']);

    expect(createReservation($setup, [roomLine($setup)], ['companyId' => $company->id])->isRefused())->toBeFalse();
});

test('it refuses a suspended company and one from another property', function (string $kind) {
    $setup = createSetup();
    $company = $kind === 'suspended'
        ? Company::factory()->for($setup['property'])->suspended()->create()
        : Company::factory()->create();

    $result = createReservation($setup, [roomLine($setup)], ['companyId' => $company->id]);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_COMPANY_NOT_AVAILABLE);
    expectNothingCreated();
})->with(['suspended', 'foreign']);

test('a booking that takes the company over its credit limit is refused unless a reason is given', function () {
    $setup = createSetup();
    $company = Company::factory()->for($setup['property'])->create(['credit_limit' => '50.00']);

    $refused = createReservation($setup, [roomLine($setup)], ['companyId' => $company->id]);

    expect($refused->refusal)->toBe(ReservationResult::REFUSAL_CREDIT_LIMIT_EXCEEDED);
    expectNothingCreated();

    $done = createReservation($setup, [roomLine($setup)], ['companyId' => $company->id, 'creditOverrideReason' => 'Owner agreed']);

    expect($done->isRefused())->toBeFalse()
        ->and($done->reservation->company_id)->toBe($company->id)
        ->and(Activity::query()->where('event', 'credit.overridden')->sole()->properties['action'])->toBe('create_reservation');
});

test('a booking under the limit or with no company is never credit checked', function () {
    $setup = createSetup();
    $roomy = Company::factory()->for($setup['property'])->create(['credit_limit' => '100000.00']);

    expect(createReservation($setup, [roomLine($setup)], ['companyId' => $roomy->id, 'creditOverrideReason' => 'x'])->isRefused())->toBeFalse()
        ->and(createReservation($setup, [roomLine($setup, 2, ['adults' => 1])])->isRefused())->toBeFalse()
        ->and(Activity::query()->where('event', 'credit.overridden')->count())->toBe(0);
});

test('it keeps who pays the taxes at check-in only for a booking with a company', function () {
    $setup = createSetup();
    $company = Company::factory()->for($setup['property'])->create();

    $withCompany = createReservation($setup, [roomLine($setup)], ['companyId' => $company->id, 'collectedTaxesPayer' => 'guest'])->reservation;
    $without = createReservation($setup, [roomLine($setup, 2, ['adults' => 1])], ['collectedTaxesPayer' => 'guest'])->reservation;

    expect($withCompany->fresh()->collected_taxes_payer)->toBe(CollectedTaxesPayer::Guest)
        ->and($without->fresh()->collected_taxes_payer)->toBeNull();
});

test('it creates a single room reservation', function () {
    $setup = createSetup();
    $company = Company::factory()->for($setup['property'])->create();

    $result = createReservation($setup, [roomLine($setup)], [
        'externalReference' => 'EXT-1',
        'companyId' => $company->id,
        'billingMode' => BillingMode::EachPays->value,
    ]);

    $reservation = $result->reservation;

    expect($result->isRefused())->toBeFalse()
        ->and($reservation->property_id)->toBe($setup['property']->id)
        ->and($reservation->booker_guest_id)->toBe($setup['guest']->id)
        ->and($reservation->created_by)->toBe($setup['user']->id)
        ->and($reservation->bookingSource->type)->toBe(BookingSourceType::Direct)
        ->and($reservation->bookingSource->property_id)->toBe($setup['property']->id)
        ->and($reservation->billing_mode)->toBe(BillingMode::EachPays)
        ->and($reservation->status->value)->toBe('confirmed')
        ->and($reservation->external_reference)->toBe('EXT-1')
        ->and($reservation->company_id)->toBe($company->id)
        ->and($reservation->group_name)->toBeNull()
        ->and($reservation->units()->count())->toBe(1)
        ->and(UnitNight::query()->count())->toBe(2);
});

test('the reference comes from the reservation document sequence', function () {
    $setup = createSetup();

    $first = createReservation($setup, [roomLine($setup)])->reservation;
    $second = createReservation($setup, [roomLine($setup)])->reservation;

    $prefix = $setup['property']->fresh()->document_prefix;

    expect($first->reference)->toMatch('/^'.$prefix.'-\d{2}100001$/')
        ->and($second->reference)->toMatch('/^'.$prefix.'-\d{2}100002$/');
});

test('each reservation gets its own short code', function () {
    $setup = createSetup();

    $first = createReservation($setup, [roomLine($setup)])->reservation;
    $second = createReservation($setup, [roomLine($setup)])->reservation;

    expect($first->short_code)->toMatch('/^[A-HJKMNP-Z2-9]{6}$/')
        ->and($second->short_code)->toMatch('/^[A-HJKMNP-Z2-9]{6}$/')
        ->and($first->short_code)->not->toBe($second->short_code);
});

test('a group has a unit for each line with its own dates, room type and plan', function () {
    $setup = createSetup();

    $result = createReservation($setup, [
        roomLine($setup, 2),
        roomLine($setup, 3, ['arrivalDate' => $setup['arrival']->addDay()->toDateString(), 'departureDate' => $setup['arrival']->addDays(4)->toDateString()]),
        bedLine($setup, 1),
    ], ['groupName' => 'Wedding party']);

    $units = $result->reservation->units()->orderBy('id')->get();

    expect($result->reservation->group_name)->toBe('Wedding party')
        ->and($units)->toHaveCount(3)
        ->and($units->pluck('room_type_id')->all())->toBe([$setup['roomType']->id, $setup['roomType']->id, $setup['dorm']->id])
        ->and($units->pluck('arrival_date')->map->toDateString()->all())->toBe([
            $setup['arrival']->toDateString(),
            $setup['arrival']->addDay()->toDateString(),
            $setup['arrival']->toDateString(),
        ]);
});

test('a bed line adds one unit for each bed', function () {
    $setup = createSetup();

    $result = createReservation($setup, [bedLine($setup, 3, 2, ['childAges' => []])]);

    $units = $result->reservation->units;

    expect($units)->toHaveCount(3)
        ->and($units->pluck('adults')->unique()->all())->toBe([1])
        ->and(UnitNight::query()->count())->toBe(6)
        ->and(UnitNight::query()->pluck('amount')->unique()->all())->toBe(['40.00'])
        ->and(app(AvailabilityService::class)->availableForStay($setup['dorm'], Date::parse($setup['arrival']), Date::parse($setup['arrival']->addDays(2))))->toBe(0);
});

test('a bed line with an override gives every bed the same total', function () {
    $setup = createSetup();

    createReservation($setup, [bedLine($setup, 2, 2, ['overrideTotal' => '50.00', 'overrideReason' => 'Hostel deal'])]);

    $totals = UnitNight::query()->get()->groupBy('reservation_unit_id')->map(fn ($nights): float => (float) $nights->sum('amount'));

    expect($totals->values()->all())->toBe([50.0, 50.0]);
});

test('a room type that sells rooms refuses more than one bed', function () {
    $setup = createSetup();

    $result = createReservation($setup, [roomLine($setup), roomLine($setup, 2, ['beds' => 2])]);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_INVALID_STAY)
        ->and($result->lineIndex)->toBe(1);
    expectNothingCreated();
});

test('a bed line needs at least one bed', function () {
    $setup = createSetup();

    expect(createReservation($setup, [bedLine($setup, 0)])->refusal)->toBe(ReservationResult::REFUSAL_INVALID_STAY);
    expectNothingCreated();
});

test('a refused line saves nothing and names the line and the night', function () {
    $setup = createSetup();

    $result = createReservation($setup, [
        roomLine($setup),
        roomLine($setup, 2, ['adults' => 0]),
        roomLine($setup),
    ]);

    expect($result->reservation)->toBeNull()
        ->and($result->refusal)->toBe(ReservationResult::REFUSAL_ADULTS_REQUIRED)
        ->and($result->lineIndex)->toBe(1);
    expectNothingCreated();

    Rate::query()->where('room_type_id', $setup['roomType']->id)->where('date', $setup['arrival']->addDay()->toDateString())->update(['amount' => null]);
    $quote = createReservation($setup, [roomLine($setup, 3)]);

    expect($quote->refusal)->toBe('rate_missing')
        ->and($quote->date->toDateString())->toBe($setup['arrival']->addDay()->toDateString());
    expectNothingCreated();
});

test('a bed line that runs out of beds rolls back the beds already added', function () {
    $setup = createSetup(beds: 3);

    $result = createReservation($setup, [roomLine($setup), bedLine($setup, 4)]);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_NOT_AVAILABLE)
        ->and($result->lineIndex)->toBe(1);
    expectNothingCreated();
});

test('two lines of one room type cannot sell more rooms than there are', function () {
    $setup = createSetup(rooms: 1);

    $result = createReservation($setup, [roomLine($setup), roomLine($setup)]);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_NOT_AVAILABLE)
        ->and($result->lineIndex)->toBe(1);
    expectNothingCreated();
});

test('the room types of the request are locked in id order before the first line', function () {
    $setup = createSetup();
    DB::enableQueryLog();

    createReservation($setup, [bedLine($setup, 1), roomLine($setup)]);

    $queries = collect(DB::getQueryLog());
    $lock = $queries->search(fn (array $query): bool => str_contains($query['query'], 'from "room_types"') && str_contains($query['query'], 'for update') && str_contains($query['query'], 'order by "id"'));
    $insert = $queries->search(fn (array $query): bool => str_contains($query['query'], 'insert into "reservations"'));

    expect($lock)->not->toBeFalse()
        ->and($lock)->toBeLessThan($insert);
});

test('an empty request is refused', function () {
    $setup = createSetup();

    $result = createReservation($setup, []);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_UNITS_REQUIRED)
        ->and($result->lineIndex)->toBeNull();
    expectNothingCreated();
});

test('a booker of another property is refused', function () {
    $setup = createSetup();
    $setup['guest'] = Guest::factory()->create();

    expect(createReservation($setup, [roomLine($setup)])->refusal)->toBe(ReservationResult::REFUSAL_BOOKER_NOT_FOUND);
    expectNothingCreated();
});

test('a merged or anonymized booker is refused', function (string $state) {
    $setup = createSetup();
    $setup['guest']->forceFill($state === 'merged'
        ? ['merged_into_id' => Guest::factory()->create(['property_id' => $setup['guest']->property_id])->id]
        : ['anonymized_at' => now()])->save();

    expect(createReservation($setup, [roomLine($setup)])->refusal)->toBe(ReservationResult::REFUSAL_BOOKER_NOT_FOUND);
    expectNothingCreated();
})->with(['merged', 'anonymized']);

test('a reservation created from a channel skips the restriction and availability checks', function () {
    $setup = createSetup(rooms: 1);
    Rate::query()->where('date', $setup['arrival']->toDateString())->update(['stop_sell' => true]);

    $result = createReservation($setup, [roomLine($setup), roomLine($setup)], ['bookingSource' => BookingSourceFactory::otaFor($setup['property']->id)], fromChannel: true);

    expect($result->isRefused())->toBeFalse()
        ->and($result->reservation->units)->toHaveCount(2);
});

test('an OTA source without the channel flag gets every check', function () {
    $setup = createSetup(rooms: 1);
    Rate::query()->where('date', $setup['arrival']->toDateString())->update(['stop_sell' => true]);

    $result = createReservation($setup, [roomLine($setup)], ['bookingSource' => BookingSourceFactory::otaFor($setup['property']->id)]);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_RESTRICTED);
    expectNothingCreated();
});

test('it logs the reservation once with its units', function () {
    $setup = createSetup();

    createReservation($setup, [roomLine($setup), bedLine($setup, 2)]);

    $created = Activity::query()->where('event', 'reservation.created')->sole();

    expect($created->causer_id)->toBe($setup['user']->id)
        ->and($created->properties['units'])->toBe(3)
        ->and(Activity::query()->where('event', 'reservation.unit_added')->count())->toBe(3);
});

test('it logs the booking source id and name', function () {
    $setup = createSetup();

    $result = createReservation($setup, [roomLine($setup)]);

    $created = Activity::query()->where('event', 'reservation.created')->sole();

    expect($created->properties['booking_source_id'])->toBe($result->reservation->booking_source_id)
        ->and($created->properties['booking_source'])->toBe('Direct')
        ->and($result->reservation->bookingSource->property_id)->toBe($setup['property']->id);
});

test('it refuses a booking source of another property', function () {
    $setup = createSetup();
    $foreign = BookingSource::factory()->create();

    $result = createReservation($setup, [roomLine($setup)], ['bookingSource' => $foreign]);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE);
    expectNothingCreated();
});

test('it accepts an inactive booking source of the property', function () {
    $setup = createSetup();
    $inactive = BookingSource::factory()->inactive()->ota()->create(['property_id' => $setup['property']->id]);

    expect(createReservation($setup, [roomLine($setup)], ['bookingSource' => $inactive])->isRefused())->toBeFalse();
});

test('each line keeps its own add-ons and a bed line gives every bed the same ones', function () {
    $setup = createSetup(beds: 3);
    $item = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'default_amount' => '50.00']);
    $perNight = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'default_amount' => '10.00', 'charging_unit' => 'per_night']);

    $result = createReservation($setup, [
        roomLine($setup, 2, ['addOns' => [['chargeItemId' => $item->id, 'quantity' => 2]]]),
        bedLine($setup, 3, 2, ['addOns' => [['chargeItemId' => $perNight->id]]]),
    ]);

    expect($result->isRefused())->toBeFalse()
        ->and(UnitAddOn::query()->where('charge_item_id', $item->id)->count())->toBe(1)
        ->and(UnitAddOn::query()->where('charge_item_id', $perNight->id)->count())->toBe(6)
        ->and(ReservationUnit::query()->whereHas('addOns')->count())->toBe(4);
});

test('a refused add-on rolls back the whole booking and does not use up the reference', function () {
    $setup = createSetup();
    $item = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'default_amount' => '50.00', 'allow_override' => false]);

    $result = createReservation($setup, [
        roomLine($setup, 2, ['addOns' => [['chargeItemId' => $item->id]]]),
        roomLine($setup, 2, ['addOns' => [['chargeItemId' => $item->id, 'unitAmount' => '1.00']]]),
    ]);

    expect($result->reservation)->toBeNull()
        ->and($result->refusal)->toBe('amount_override_not_allowed')
        ->and($result->lineIndex)->toBe(1)
        ->and(UnitAddOn::query()->count())->toBe(0);
    expectNothingCreated();
});

test('a rate with rooms per booking is offered only to bookings with that many rooms', function () {
    $setup = createSetup(rooms: 6);
    $setup['plan']->update(['min_rooms' => 1, 'max_rooms' => 4]);
    $group = RatePlan::factory()->for($setup['property'])->create(['name' => 'Group Rate', 'min_rooms' => 5]);
    $group->roomTypes()->attach($setup['roomType']);

    for ($night = 0; $night < 2; $night++) {
        Rate::factory()->create(['rate_plan_id' => $group->id, 'room_type_id' => $setup['roomType']->id, 'date' => $setup['arrival']->addDays($night)->toDateString(), 'amount' => '80.00']);
    }

    $groupLine = fn (): array => roomLine($setup, overrides: ['ratePlanId' => $group->id]);

    $tooFew = createReservation($setup, [$groupLine(), $groupLine(), $groupLine()]);
    expect($tooFew->refusal)->toBe(ReservationResult::REFUSAL_ROOMS_BELOW_MIN)->and($tooFew->lineIndex)->toBe(0);
    expectNothingCreated();

    $tooMany = createReservation($setup, array_fill(0, 5, roomLine($setup)));
    expect($tooMany->refusal)->toBe(ReservationResult::REFUSAL_ROOMS_ABOVE_MAX);
    expectNothingCreated();

    expect(createReservation($setup, array_fill(0, 4, roomLine($setup)))->isRefused())->toBeFalse()
        ->and(createReservation($setup, [$groupLine(), $groupLine()], ['bookingSource' => BookingSourceFactory::otaFor($setup['property']->id)], fromChannel: true)->isRefused())->toBeFalse();
});

test('a dorm bed does not count as a room for rooms per booking', function () {
    $setup = createSetup();
    $setup['plan']->update(['min_rooms' => 2]);

    $result = createReservation($setup, [roomLine($setup), bedLine($setup, 2)]);

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_ROOMS_BELOW_MIN);
});

test('adding a room checks the rooms the reservation will have', function () {
    $setup = createSetup(rooms: 6);
    $reservation = createReservation($setup, array_fill(0, 4, roomLine($setup)))->reservation;
    $setup['plan']->update(['max_rooms' => 4]);

    $result = app(AddUnit::class)($setup['user'], $reservation, NewUnitData::from(roomLine($setup)));

    expect($result->refusal)->toBe(ReservationResult::REFUSAL_ROOMS_ABOVE_MAX)
        ->and($reservation->units()->count())->toBe(4);
});

test('a package priced by pax tier prices every room from the whole party of the booking', function () {
    $setup = createSetup();
    $package = RatePlan::factory()->for($setup['property'])->package(nights: 2)->create();
    $package->roomTypes()->attach($setup['roomType']);
    $arrival = $setup['arrival']->toDateString();
    PackagePrice::factory()->for($package)->create(['room_type_id' => $setup['roomType']->id, 'arrival_from' => $arrival, 'arrival_to' => $arrival, 'min_pax' => 1, 'max_pax' => 2, 'amount' => '600.00']);
    PackagePrice::factory()->for($package)->create(['room_type_id' => $setup['roomType']->id, 'arrival_from' => $arrival, 'arrival_to' => $arrival, 'min_pax' => 3, 'max_pax' => 5, 'amount' => '500.00']);
    $line = roomLine($setup, 2, ['ratePlanId' => $package->id]);

    $result = createReservation($setup, [$line, $line]);

    expect($result->isRefused())->toBeFalse()
        ->and((string) UnitNight::query()->sum('amount'))->toBe('2000.00');

    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReservationsManage])->create())
        ->postJson(route('reservations.quote', $setup['property']->code), [
            'room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $package->id, 'arrival_date' => $arrival,
            'departure_date' => $setup['arrival']->addDays(2)->toDateString(), 'adults' => 2, 'party' => ['adults' => 4],
        ])
        ->assertOk()
        ->assertJsonPath('unitTotal', '1000.00');
});
