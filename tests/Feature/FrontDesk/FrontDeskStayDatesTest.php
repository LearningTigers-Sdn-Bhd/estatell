<?php

use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\ExtendDepartureTime;
use App\Actions\FrontDesk\ExtendStay;
use App\Actions\FrontDesk\ProcessEarlyDeparture;
use App\Actions\FrontDesk\StayDatesResult;
use App\Actions\FrontDesk\UnitStayResult;
use App\Enums\ChargingUnit;
use App\Enums\PackageUnit;
use App\Enums\PolicyScope;
use App\Enums\PricingBasis;
use App\Enums\SellUnit;
use App\Enums\SystemTransactionCode;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\UnitStatus;
use App\Events\ReservationChanged;
use App\Events\StayDatesChanged;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\PropertySetting;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomRevenuePolicy;
use App\Models\RoomType;
use App\Models\TransactionCode;
use App\Models\TransportDeparture;
use App\Models\TransportRun;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Models\User;
use App\Services\Packages\PackageStayDates;
use App\Services\Reservations\UnitActionPreview;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

/**
 * A live property with an open business date (today), the early departure (100% of the unused nights) and late
 * check-out (50% of one night) policies with their charge codes, a room type with two rooms, a plan with a 120.00 rate
 * from today for ten nights, and a Confirmed unit that arrives tomorrow for three nights (100.00 a night booked, room
 * 101 assigned).
 *
 * @param  array<string, mixed>  $unit
 * @return array{property: Property, actor: User, reservation: Reservation, unit: ReservationUnit, roomType: RoomType, plan: RatePlan, rooms: Collection<int, Room>}
 */
function datesSetup(array $unit = []): array
{
    $property = Property::factory()->live()->create();
    PropertySetting::factory()->for($property)->create();
    BusinessDate::factory()->create(['property_id' => $property->id]);

    foreach ([[SystemTransactionCode::EarlyDepartureRevenue, PolicyScope::UnusedNights, '100.00'], [SystemTransactionCode::LateCheckoutRevenue, PolicyScope::OneCharge, '50.00']] as [$code, $scope, $percent]) {
        TransactionCode::factory()->for($property)->system($code)->create();
        RoomRevenuePolicy::factory()->for($property)->percentage($percent)->forCode($code, $scope)->create();
    }

    $roomType = RoomType::factory()->for($property)->create();
    $rooms = Room::factory()->count(2)->for($property)->create(['room_type_id' => $roomType->id]);
    $plan = RatePlan::factory()->for($property)->create();
    $plan->roomTypes()->attach($roomType);

    for ($day = 0; $day < 10; $day++) {
        Rate::factory()->create(['rate_plan_id' => $plan->id, 'room_type_id' => $roomType->id, 'date' => today()->addDays($day)->toDateString(), 'amount' => '120.00']);
    }

    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => today()->addDay()->toDateString(),
        'departure_date' => today()->addDays(4)->toDateString(),
        ...$unit,
    ]);
    $unit->nights()->update(['room_id' => $rooms->first()->id]);

    return ['property' => $property, 'actor' => User::factory()->create(['property_id' => $property->id]), 'reservation' => $reservation, 'unit' => $unit, 'roomType' => $roomType, 'plan' => $plan, 'rooms' => $rooms];
}

/**
 * @param  array{unit: ReservationUnit, actor: User}  $setup
 */
function changeDates(array $setup, ?CarbonInterface $arrival = null, ?CarbonInterface $departure = null, bool $doNotCharge = false, ?string $reason = null, ?string $expectedFee = null, ?string $override = null): StayDatesResult
{
    return app(ChangeUnitDates::class)($setup['actor'], $setup['unit'], $arrival ?? $setup['unit']->arrival_date, $departure ?? $setup['unit']->departure_date, $doNotCharge, $reason, $expectedFee, $override);
}

/**
 * @return array<string, string>
 */
function nightAmounts(ReservationUnit $unit): array
{
    return $unit->nights()->orderBy('date')->get()->mapWithKeys(fn ($night): array => [$night->date->toDateString() => $night->amount])->all();
}

test('extending a stay prices only the new nights, keeps the old nights and the room, and logs it', function () {
    $setup = datesSetup();
    $oldNights = nightAmounts($setup['unit']);

    $result = changeDates($setup, departure: today()->addDays(6));

    $nights = $setup['unit']->nights()->orderBy('date')->get();
    $log = Activity::query()->where('event', 'reservation.unit_dates_changed')->sole();

    expect($result->isRefused())->toBeFalse()
        ->and($setup['unit']->fresh()->departure_date->toDateString())->toBe(today()->addDays(6)->toDateString())
        ->and($nights->pluck('amount')->all())->toBe(['100.00', '100.00', '100.00', '120.00', '120.00'])
        ->and(array_slice(nightAmounts($setup['unit']), 0, 3))->toBe($oldNights)
        ->and($nights->pluck('room_id')->unique()->all())->toBe([$setup['rooms']->first()->id])
        ->and($result->previousTotal->getAmount()->__toString())->toBe('300.00')
        ->and($result->newTotal->getAmount()->__toString())->toBe('540.00')
        ->and($result->unassignedNights)->toBe(0)
        ->and($result->feeCharged)->toBeFalse()
        ->and(FolioLine::query()->count())->toBe(0)
        ->and($log->causer_id)->toBe($setup['actor']->id)
        ->and($log->subject_id)->toBe($setup['reservation']->id)
        ->and($log->properties['previous_departure_date'])->toBe(today()->addDays(4)->toDateString())
        ->and($log->properties['total'])->toBe('540.00');
});

test('extending gives each nightly add-on rows for the new nights and leaves the others', function () {
    $setup = datesSetup();
    $nightly = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'charging_unit' => ChargingUnit::PerNight]);
    $perStay = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'charging_unit' => ChargingUnit::PerStay]);

    foreach ([1, 2, 3] as $offset) {
        UnitAddOn::factory()->create(['reservation_unit_id' => $setup['unit']->id, 'charge_item_id' => $nightly->id, 'unit_amount' => '15.00', 'service_date' => today()->addDays($offset)->toDateString()]);
    }

    UnitAddOn::factory()->create(['reservation_unit_id' => $setup['unit']->id, 'charge_item_id' => $perStay->id]);

    changeDates($setup, departure: today()->addDays(6));

    $rows = $setup['unit']->addOns()->where('charge_item_id', $nightly->id)->orderBy('service_date')->get();

    expect($rows)->toHaveCount(5)
        ->and($rows->pluck('unit_amount')->unique()->all())->toBe(['15.00'])
        ->and($rows->last()->service_date->toDateString())->toBe(today()->addDays(5)->toDateString())
        ->and($setup['unit']->addOns()->where('charge_item_id', $perStay->id)->count())->toBe(1);
});

test('extending keeps the adult row and each child price row of a per-guest-night add-on', function () {
    $setup = datesSetup();
    $group = PropertyAgeGroup::factory()->create(['property_id' => $setup['property']->id, 'label' => 'Child', 'min_age' => 4, 'max_age' => 11]);
    $item = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'charging_unit' => ChargingUnit::PerGuestNight]);

    foreach ([1, 2, 3] as $offset) {
        $date = today()->addDays($offset)->toDateString();
        UnitAddOn::factory()->create(['reservation_unit_id' => $setup['unit']->id, 'charge_item_id' => $item->id, 'quantity' => 2, 'unit_amount' => '30.00', 'service_date' => $date]);
        UnitAddOn::factory()->create(['reservation_unit_id' => $setup['unit']->id, 'charge_item_id' => $item->id, 'quantity' => 1, 'unit_amount' => '15.00', 'service_date' => $date, 'property_age_group_id' => $group->id]);
    }

    changeDates($setup, departure: today()->addDays(6));

    $new = $setup['unit']->addOns()->whereDate('service_date', '>=', today()->addDays(4)->toDateString())->orderBy('service_date')->orderBy('id')->get();

    expect($new)->toHaveCount(4)
        ->and($new->map(fn (UnitAddOn $row): array => [$row->quantity, $row->unit_amount, $row->property_age_group_id])->all())->toBe([
            [2, '30.00', null], [1, '15.00', $group->id],
            [2, '30.00', null], [1, '15.00', $group->id],
        ]);
});

test('an in-house unit can be extended, and the new night keeps its room', function () {
    $setup = datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay(), 'arrival_date' => today()->subDay()->toDateString(), 'departure_date' => today()->addDay()->toDateString()]);

    $result = app(ExtendStay::class)($setup['actor'], $setup['unit'], today()->addDays(3));

    expect($result->isRefused())->toBeFalse()
        ->and($setup['unit']->nights()->count())->toBe(4)
        ->and($setup['unit']->nights()->whereNull('room_id')->count())->toBe(0);
});

test('a new night whose room is taken stays unassigned and is counted', function () {
    $setup = datesSetup();
    $other = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $setup['property']->id]))->withNights()->create([
        'room_type_id' => $setup['roomType']->id,
        'rate_plan_id' => $setup['plan']->id,
        'arrival_date' => today()->addDays(4)->toDateString(),
        'departure_date' => today()->addDays(5)->toDateString(),
    ]);
    $other->nights()->update(['room_id' => $setup['rooms']->first()->id]);

    $result = changeDates($setup, departure: today()->addDays(5));

    expect($result->isRefused())->toBeFalse()
        ->and($result->unassignedNights)->toBe(1)
        ->and($setup['unit']->nights()->whereNull('room_id')->count())->toBe(1);
});

test('a stay moved to dates that do not overlap keeps its room when it is free', function (int $arrival, int $departure) {
    $setup = datesSetup(['arrival_date' => today()->addDays(3)->toDateString(), 'departure_date' => today()->addDays(5)->toDateString()]);

    $result = changeDates($setup, today()->addDays($arrival), today()->addDays($departure));

    expect($result->isRefused())->toBeFalse()
        ->and($result->unassignedNights)->toBe(0)
        ->and($setup['unit']->nights()->orderBy('date')->pluck('room_id')->all())->toBe([$setup['rooms']->first()->id, $setup['rooms']->first()->id]);
})->with(['later' => [6, 8], 'earlier' => [0, 2]]);

test('a stay moved to dates that do not overlap has no room when its room is taken or archived', function (bool $archived) {
    $setup = datesSetup(['departure_date' => today()->addDays(3)->toDateString()]);
    $room = $setup['rooms']->first();

    if ($archived) {
        $room->forceFill(['archived_at' => now()])->save();
    } else {
        $other = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $setup['property']->id]))->withNights()->create([
            'room_type_id' => $setup['roomType']->id,
            'rate_plan_id' => $setup['plan']->id,
            'arrival_date' => today()->addDays(6)->toDateString(),
            'departure_date' => today()->addDays(7)->toDateString(),
        ]);
        $other->nights()->update(['room_id' => $room->id]);
    }

    $result = changeDates($setup, today()->addDays(5), today()->addDays(7));

    expect($result->isRefused())->toBeFalse()
        ->and($result->unassignedNights)->toBe(2)
        ->and($setup['unit']->nights()->whereNull('room_id')->count())->toBe(2);
})->with(['taken' => false, 'archived' => true]);

test('moving the arrival earlier or later adds or removes nights at the front with no fee', function () {
    $setup = datesSetup();

    $earlier = changeDates($setup, arrival: today());

    expect($earlier->isRefused())->toBeFalse()
        ->and(array_keys(nightAmounts($setup['unit']))[0])->toBe(today()->toDateString())
        ->and(nightAmounts($setup['unit'])[today()->toDateString()])->toBe('120.00');

    $setup['unit']->refresh();
    $later = changeDates($setup, arrival: today()->addDays(2));

    expect($later->isRefused())->toBeFalse()
        ->and($later->feeCharged)->toBeFalse()
        ->and(array_keys(nightAmounts($setup['unit'])))->toBe([today()->addDays(2)->toDateString(), today()->addDays(3)->toDateString()])
        ->and(FolioLine::query()->count())->toBe(0);
});

test('a shorter stay of a checked-in unit posts the early departure fee, removes the unused nights and their unposted add-ons', function () {
    $setup = datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]);
    $nightly = ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'charging_unit' => ChargingUnit::PerNight]);

    foreach ([1, 2, 3] as $offset) {
        UnitAddOn::factory()->create(['reservation_unit_id' => $setup['unit']->id, 'charge_item_id' => $nightly->id, 'service_date' => today()->addDays($offset)->toDateString()]);
    }

    $result = changeDates($setup, departure: today()->addDays(3));

    $line = FolioLine::query()->whereNull('parent_line_id')->sole();
    $log = Activity::query()->where('event', 'reservation.unit_dates_changed')->sole();

    expect($result->isRefused())->toBeFalse()
        ->and($result->fee)->toBe('100.00')
        ->and($result->feeCharged)->toBeTrue()
        ->and($setup['unit']->fresh()->departure_date->toDateString())->toBe(today()->addDays(3)->toDateString())
        ->and($setup['unit']->nights()->count())->toBe(2)
        ->and($setup['unit']->addOns()->count())->toBe(2)
        ->and($line->amount)->toBe('100.00')
        ->and($line->idempotency_key)->toBe('early_departure:'.$setup['unit']->id.':1')
        ->and($log->properties['fee'])->toBe('100.00')
        ->and($log->properties['total'])->toBe('200.00');
});

test('a shorter stay of a confirmed unit changes dates with no fee and no policy check', function () {
    $setup = datesSetup();

    $result = changeDates($setup, departure: today()->addDays(3), expectedFee: '80.00');
    $log = Activity::query()->where('event', 'reservation.unit_dates_changed')->sole();

    expect($result->isRefused())->toBeFalse()
        ->and($result->fee)->toBe('0.00')
        ->and($result->feeCharged)->toBeFalse()
        ->and(FolioLine::query()->count())->toBe(0)
        ->and($setup['unit']->fresh()->departure_date->toDateString())->toBe(today()->addDays(3)->toDateString())
        ->and($setup['unit']->nights()->count())->toBe(2)
        ->and(array_keys(nightAmounts($setup['unit'])))->toBe([today()->addDay()->toDateString(), today()->addDays(2)->toDateString()])
        ->and($log->properties['fee'])->toBe('0.00')
        ->and($log->properties['total'])->toBe('200.00');
});

test('a shorter stay of a checked-in unit with do not charge posts no fee, and a stale fee is refused', function () {
    $setup = datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]);

    $stale = changeDates($setup, departure: today()->addDays(3), expectedFee: '80.00');

    expect($stale->refusal)->toBe(UnitStayResult::REFUSAL_FEE_CHANGED)
        ->and($setup['unit']->nights()->count())->toBe(3);

    $waived = changeDates($setup, departure: today()->addDays(3), doNotCharge: true, reason: 'Family emergency');

    expect($waived->isRefused())->toBeFalse()
        ->and($waived->feeCharged)->toBeFalse()
        ->and($waived->fee)->toBe('100.00')
        ->and(FolioLine::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'reservation.unit_dates_changed')->sole()->properties['reason'])->toBe('Family emergency');
});

test('a change that moves the arrival too is not an early departure', function () {
    $setup = datesSetup();

    $result = changeDates($setup, arrival: today(), departure: today()->addDays(3));

    expect($result->isRefused())->toBeFalse()
        ->and($result->feeCharged)->toBeFalse()
        ->and(FolioLine::query()->count())->toBe(0)
        ->and(array_keys(nightAmounts($setup['unit'])))->toBe([today()->toDateString(), today()->addDay()->toDateString(), today()->addDays(2)->toDateString()]);
});

test('a stay moved wholly before its old arrival keeps the dates valid while it is saved', function () {
    $setup = datesSetup();

    $result = changeDates($setup, arrival: today(), departure: today()->addDay());

    expect($result->isRefused())->toBeFalse()
        ->and($result->feeCharged)->toBeFalse()
        ->and(array_keys(nightAmounts($setup['unit'])))->toBe([today()->toDateString()])
        ->and($setup['unit']->refresh()->departure_date->toDateString())->toBe(today()->addDay()->toDateString());
});

test('a restriction on the new nights needs an override reason', function () {
    $setup = datesSetup();
    Rate::query()->where('rate_plan_id', $setup['plan']->id)->whereDate('date', today()->addDays(4))->update(['stop_sell' => true]);

    $refused = changeDates($setup, departure: today()->addDays(5));

    expect($refused->refusal)->toBe(UnitStayResult::REFUSAL_RESTRICTED)
        ->and($setup['unit']->nights()->count())->toBe(3);

    $overridden = changeDates($setup, departure: today()->addDays(5), override: 'Manager agreed');

    expect($overridden->isRefused())->toBeFalse()
        ->and(Activity::query()->where('event', 'reservation.unit_dates_changed')->sole()->properties['restriction_override_reason'])->toBe('Manager agreed');
});

/**
 * The setup's unit on a 3-night package at 300.00 a night (a price set by the package booking), with an Extra nights
 * plan at 80.00 a night.
 *
 * @return array<string, mixed>
 */
function packageDatesSetup(array $unit = []): array
{
    $setup = datesSetup($unit);
    $extra = RatePlan::factory()->for($setup['property'])->create(['name' => 'Additional night']);
    $extra->roomTypes()->attach($setup['roomType']);

    for ($day = 0; $day < 12; $day++) {
        Rate::factory()->create(['rate_plan_id' => $extra->id, 'room_type_id' => $setup['roomType']->id, 'date' => today()->addDays($day)->toDateString(), 'amount' => '80.00']);
    }

    $setup['plan']->forceFill(['pricing_basis' => PricingBasis::Package, 'package_unit' => PackageUnit::PerGuest, 'fixed_nights' => 3, 'extra_night_rate_plan_id' => $extra->id])->save();
    $setup['unit']->nights()->update(['override_amount' => '300.00', 'amount' => '300.00']);

    return [...$setup, 'extra' => $extra];
}

test('a package moved to later dates before arrival keeps its price and its nights', function () {
    $setup = packageDatesSetup();

    $result = changeDates($setup, arrival: today()->addDays(5), departure: today()->addDays(8));

    $nights = $setup['unit']->nights()->orderBy('date')->get();

    expect($result->isRefused())->toBeFalse()
        ->and($nights->pluck('date')->map->toDateString()->all())->toBe([today()->addDays(5)->toDateString(), today()->addDays(6)->toDateString(), today()->addDays(7)->toDateString()])
        ->and($nights->pluck('amount')->all())->toBe(['300.00', '300.00', '300.00'])
        ->and($nights->pluck('override_amount')->all())->toBe(['300.00', '300.00', '300.00'])
        ->and($nights->pluck('rate_plan_id')->unique()->all())->toBe([$setup['plan']->id])
        ->and($result->newTotal->getAmount()->__toString())->toBe('900.00');
});

test('a package shortened before arrival keeps the whole package price', function () {
    $setup = packageDatesSetup();

    $result = changeDates($setup, departure: today()->addDays(3));

    expect($result->isRefused())->toBeFalse()
        ->and(array_values(nightAmounts($setup['unit'])))->toBe(['450.00', '450.00'])
        ->and($result->newTotal->getAmount()->__toString())->toBe('900.00')
        ->and(FolioLine::query()->count())->toBe(0);
});

test('nights beyond a package are priced on its Extra nights plan', function () {
    $setup = packageDatesSetup();

    $result = app(ExtendStay::class)($setup['actor'], $setup['unit'], today()->addDays(6));

    $nights = $setup['unit']->nights()->orderBy('date')->get();

    expect($result->isRefused())->toBeFalse()
        ->and($nights->pluck('amount')->all())->toBe(['300.00', '300.00', '300.00', '80.00', '80.00'])
        ->and($nights->pluck('rate_plan_id')->all())->toBe([$setup['plan']->id, $setup['plan']->id, $setup['plan']->id, $setup['extra']->id, $setup['extra']->id])
        ->and($nights->last()->override_amount)->toBeNull()
        ->and($result->newTotal->getAmount()->__toString())->toBe('1060.00')
        ->and(Activity::query()->where('event', 'reservation.unit_dates_changed')->sole()->properties['extra_night_rate_plan_id'])->toBe($setup['extra']->id);
});

test('a dorm bed on a package takes its extra nights from the Extra nights for dorm beds plan', function () {
    $setup = packageDatesSetup();
    $setup['roomType']->update(['sell_unit' => SellUnit::Bed]);

    $plan = fn () => app(PackageStayDates::class)->plan($setup['unit'], today()->addDay()->toImmutable(), today()->addDays(5)->toImmutable());

    expect($plan()->refusal)->toBe(PackageStayDates::REFUSAL_EXTRA_PLAN_MISSING);

    $setup['plan']->forceFill(['extra_bed_night_rate_plan_id' => $setup['extra']->id, 'extra_night_rate_plan_id' => null])->save();

    expect($plan()->extraPlan->id)->toBe($setup['extra']->id)
        ->and($plan()->extraDates)->toHaveCount(1);
});

test('a package guest who leaves early pays the unused package nights, whatever the policy', function () {
    $setup = packageDatesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]);
    RoomRevenuePolicy::query()->where('property_id', $setup['property']->id)->where('code', SystemTransactionCode::EarlyDepartureRevenue)->delete();
    RoomRevenuePolicy::factory()->for($setup['property'])->forCode(SystemTransactionCode::EarlyDepartureRevenue, PolicyScope::UnusedNights)->create();

    $result = changeDates($setup, departure: today()->addDays(2));

    expect($result->isRefused())->toBeFalse()
        ->and($result->fee)->toBe('600.00')
        ->and($result->feeCharged)->toBeTrue()
        ->and(FolioLine::query()->whereNull('parent_line_id')->sole()->amount)->toBe('600.00')
        ->and($setup['unit']->nights()->count())->toBe(1);
});

test('staff can leave the unused package nights uncharged, with a reason', function () {
    $setup = packageDatesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]);

    $result = changeDates($setup, departure: today()->addDays(2), doNotCharge: true, reason: 'River cruise cancelled by the lodge');

    expect($result->isRefused())->toBeFalse()
        ->and($result->feeCharged)->toBeFalse()
        ->and(FolioLine::query()->count())->toBe(0);
});

test('the change dates preview prices a package as the change will', function () {
    $setup = packageDatesSetup();
    $preview = app(UnitActionPreview::class);

    expect($preview->dates($setup['unit'], today()->addDay(), today()->addDays(3))->newTotal)->toBe('900.00')
        ->and($preview->dates($setup['unit'], today()->addDay(), today()->addDays(6))->newTotal)->toBe('1060.00');

    $setup['plan']->forceFill(['extra_night_rate_plan_id' => null])->save();

    expect($preview->dates($setup['unit'], today()->addDay(), today()->addDays(6))->error)->toBe('Nights beyond the package need an Extra nights plan for this room type. Set one on the package in Settings › Rate plans.');
});

test('changing dates is refused and writes nothing', function (string $case, string $refusal) {
    $setup = match ($case) {
        'checked out' => datesSetup(['status' => UnitStatus::CheckedOut, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()]),
        'cancelled' => datesSetup(['status' => UnitStatus::Cancelled]),
        'no business date' => tap(datesSetup(), fn (array $setup) => BusinessDate::query()->where('property_id', $setup['property']->id)->delete()),
        'policy missing', 'reason missing' => datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]),
        'invalid stay', 'unchanged', 'arrival in the past', 'sold out', 'no rate' => datesSetup(),
        'package plan' => tap(datesSetup(), fn (array $setup) => $setup['plan']->update(['pricing_basis' => PricingBasis::Package, 'package_unit' => PackageUnit::PerGuest, 'fixed_nights' => 3])),
        'in-house arrival moved' => datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay(), 'arrival_date' => today()->subDay()->toDateString(), 'departure_date' => today()->addDay()->toDateString()]),
        'in-house departure in the past' => datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDays(3), 'arrival_date' => today()->subDays(3)->toDateString(), 'departure_date' => today()->addDay()->toDateString()]),
    };

    if ($case === 'sold out') {
        ReservationUnit::factory()->count(2)->withNights()->for(Reservation::factory()->create(['property_id' => $setup['property']->id]))->create([
            'room_type_id' => $setup['roomType']->id,
            'rate_plan_id' => $setup['plan']->id,
            'arrival_date' => today()->addDays(4)->toDateString(),
            'departure_date' => today()->addDays(5)->toDateString(),
        ]);
    }

    if ($case === 'policy missing') {
        RoomRevenuePolicy::query()->where('property_id', $setup['property']->id)->delete();
    }

    $unit = $setup['unit'];
    $departure = $unit->departure_date->toImmutable();
    $arrival = $unit->arrival_date->toImmutable();
    $before = nightAmounts($unit);

    $result = match ($case) {
        'invalid stay' => changeDates($setup, departure: $arrival),
        'unchanged' => changeDates($setup),
        'arrival in the past' => changeDates($setup, arrival: today()->subDay()),
        'in-house arrival moved' => changeDates($setup, arrival: today()->subDays(2)),
        'in-house departure in the past' => changeDates($setup, departure: today()->subDay()),
        'sold out' => changeDates($setup, departure: today()->addDays(5)),
        'no rate' => changeDates($setup, departure: today()->addDays(12)),
        'policy missing', 'reason missing' => changeDates($setup, departure: today()->addDays(3), doNotCharge: $case === 'reason missing'),
        default => changeDates($setup, departure: $departure->addDay()),
    };

    expect($result->refusal)->toBe($refusal)
        ->and(nightAmounts($unit))->toBe($before)
        ->and($unit->fresh()->departure_date->toDateString())->toBe($departure->toDateString())
        ->and($unit->fresh()->arrival_date->toDateString())->toBe($arrival->toDateString())
        ->and(FolioLine::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
})->with([
    ['checked out', UnitStayResult::REFUSAL_INVALID_STATUS],
    ['cancelled', UnitStayResult::REFUSAL_INVALID_STATUS],
    ['no business date', UnitStayResult::REFUSAL_NO_BUSINESS_DATE],
    ['invalid stay', UnitStayResult::REFUSAL_INVALID_STAY],
    ['unchanged', UnitStayResult::REFUSAL_DATES_UNCHANGED],
    ['arrival in the past', UnitStayResult::REFUSAL_ARRIVAL_IN_PAST],
    ['in-house arrival moved', UnitStayResult::REFUSAL_ARRIVAL_LOCKED],
    ['in-house departure in the past', UnitStayResult::REFUSAL_DEPARTURE_IN_PAST],
    ['package plan', PackageStayDates::REFUSAL_EXTRA_PLAN_MISSING],
    ['sold out', UnitStayResult::REFUSAL_NOT_AVAILABLE],
    ['no rate', 'rate_missing'],
    ['policy missing', UnitStayResult::REFUSAL_POLICY_NOT_FOUND],
    ['reason missing', UnitStayResult::REFUSAL_REASON_REQUIRED],
]);

test('extend stay refuses a date that is not later and writes nothing', function () {
    $setup = datesSetup();

    $result = app(ExtendStay::class)($setup['actor'], $setup['unit'], $setup['unit']->departure_date);

    expect($result->refusal)->toBe(UnitStayResult::REFUSAL_NOT_AN_EXTENSION)
        ->and($setup['unit']->nights()->count())->toBe(3)
        ->and(Activity::query()->count())->toBe(0);
});

/**
 * A CheckedIn unit on its departure date, with a standard 11:00 departure time and a booked rate of 100.00 a night.
 *
 * @return array{property: Property, actor: User, reservation: Reservation, unit: ReservationUnit, roomType: RoomType, plan: RatePlan, rooms: Collection<int, Room>}
 */
function lateCheckoutSetup(): array
{
    return datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay(), 'arrival_date' => today()->subDay()->toDateString(), 'departure_date' => today()->toDateString(), 'departure_time' => '11:00:00']);
}

function lateCheckout(array $setup, string $time = '16:00', bool $doNotCharge = false, ?string $reason = null, ?string $expectedFee = null): UnitStayResult
{
    return app(ExtendDepartureTime::class)($setup['actor'], $setup['unit'], $time, $doNotCharge, $reason, $expectedFee);
}

test('a late check-out moves the departure time and posts half a night', function () {
    $setup = lateCheckoutSetup();

    $result = lateCheckout($setup);

    $line = FolioLine::query()->whereNull('parent_line_id')->sole();
    $log = Activity::query()->where('event', 'reservation.unit_departure_time_extended')->sole();

    expect($result->isRefused())->toBeFalse()
        ->and($setup['unit']->fresh()->departure_time)->toBe('16:00:00')
        ->and($setup['unit']->fresh()->departure_date->toDateString())->toBe(today()->toDateString())
        ->and($line->amount)->toBe('50.00')
        ->and($line->idempotency_key)->toBe('late_checkout:'.$setup['unit']->id.':1')
        ->and($log->properties['previous_departure_time'])->toBe('11:00')
        ->and($log->properties['departure_time'])->toBe('16:00')
        ->and($log->properties['fee_folio_line_id'])->toBe($line->id)
        ->and($log->causer_id)->toBe($setup['actor']->id);
});

test('a second late check-out on the same day is charged again', function () {
    $setup = lateCheckoutSetup();

    lateCheckout($setup, '14:00');
    lateCheckout($setup, '18:00');

    expect(FolioLine::query()->orderBy('id')->pluck('idempotency_key')->all())
        ->toBe(['late_checkout:'.$setup['unit']->id.':1', 'late_checkout:'.$setup['unit']->id.':2'])
        ->and($setup['unit']->fresh()->departure_time)->toBe('18:00:00');
});

test('a late check-out with do not charge posts no fee', function () {
    $setup = lateCheckoutSetup();

    $result = lateCheckout($setup, doNotCharge: true, reason: 'Guest of the owner');

    expect($result->isRefused())->toBeFalse()
        ->and($setup['unit']->fresh()->departure_time)->toBe('16:00:00')
        ->and(FolioLine::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'reservation.unit_departure_time_extended')->sole()->properties['reason'])->toBe('Guest of the owner');
});

test('a late check-out is refused and writes nothing', function (string $case, string $refusal) {
    $setup = match ($case) {
        'not in-house' => datesSetup(),
        'not departure date' => datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now(), 'arrival_date' => today()->toDateString(), 'departure_date' => today()->addDay()->toDateString()]),
        'no business date' => tap(lateCheckoutSetup(), fn (array $setup) => BusinessDate::query()->where('property_id', $setup['property']->id)->delete()),
        default => lateCheckoutSetup(),
    };

    if ($case === 'policy missing') {
        RoomRevenuePolicy::query()->where('property_id', $setup['property']->id)->delete();
    }

    $time = match ($case) {
        'same time' => '11:00',
        'earlier time' => '09:30',
        'not a time' => '24:30',
        default => '16:00',
    };

    $before = $setup['unit']->fresh()->departure_time;
    $result = lateCheckout($setup, $time, doNotCharge: $case === 'reason missing', expectedFee: $case === 'stale fee' ? '10.00' : null);
    $departureTime = $setup['unit']->fresh()->departure_time;

    expect($result->refusal)->toBe($refusal)
        ->and($departureTime)->toBe($before)
        ->and(FolioLine::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
})->with([
    ['not in-house', UnitStayResult::REFUSAL_INVALID_STATUS],
    ['not departure date', UnitStayResult::REFUSAL_NOT_DEPARTURE_DATE],
    ['no business date', UnitStayResult::REFUSAL_NO_BUSINESS_DATE],
    ['same time', UnitStayResult::REFUSAL_TIME_NOT_LATER],
    ['earlier time', UnitStayResult::REFUSAL_TIME_NOT_LATER],
    ['not a time', UnitStayResult::REFUSAL_TIME_NOT_LATER],
    ['reason missing', UnitStayResult::REFUSAL_REASON_REQUIRED],
    ['policy missing', UnitStayResult::REFUSAL_POLICY_NOT_FOUND],
    ['stale fee', UnitStayResult::REFUSAL_FEE_CHANGED],
]);

test('changing the dates tells the channels about the old and the new nights', function () {
    Event::fake([ReservationChanged::class]);
    $setup = datesSetup();

    changeDates($setup, departure: today()->addDays(6));

    Event::assertDispatched(ReservationChanged::class, fn (ReservationChanged $event): bool => $event->roomTypeId === $setup['roomType']->id
        && $event->dateFrom === today()->addDay()->toDateString()
        && $event->dateTo === today()->addDays(5)->toDateString());
});

test('extending the stay or the departure time tells the door locks', function () {
    Event::fake([StayDatesChanged::class]);
    $stay = datesSetup(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay(), 'arrival_date' => today()->subDay()->toDateString(), 'departure_date' => today()->addDay()->toDateString()]);

    app(ExtendStay::class)($stay['actor'], $stay['unit'], today()->addDays(3));
    Event::assertDispatchedTimes(StayDatesChanged::class, 1);

    expect(lateCheckout(lateCheckoutSetup())->isRefused())->toBeFalse();
    Event::assertDispatchedTimes(StayDatesChanged::class, 2);
});

/**
 * A scheduled boat trip for the unit, on a departure of its direction (Boat in 09:00 → 09:45, Boat out 08:00 → 08:30),
 * moved onto a sailing of its date and ticked.
 *
 * @param  array{property: Property, actor: User, unit: ReservationUnit}  $setup
 */
function datesBoatTrip(array $setup, TransportDirection $direction): UnitTransportLeg
{
    $departure = TransportDeparture::factory()->for($setup['property'])->create($direction === TransportDirection::In
        ? ['direction' => $direction, 'leaves_at' => '09:00', 'arrives_at' => '09:45']
        : ['direction' => $direction, 'leaves_at' => '08:00', 'arrives_at' => '08:30']);
    $sailing = TransportRun::factory()->forDeparture($departure)->create(['date' => $setup['unit']->{$direction->tripDateColumn()}->toDateString()]);

    return UnitTransportLeg::factory()->create([
        'property_id' => $setup['property']->id,
        'reservation_unit_id' => $setup['unit']->id,
        'direction' => $direction,
        'transport_departure_id' => $departure->id,
        'transport_run_id' => $sailing->id,
        'ticked_at' => now(),
        'ticked_by' => $setup['actor']->id,
    ]);
}

test('moving the arrival takes the Boat in trip off its sailing and gives the unit the new date\'s boat time', function () {
    $setup = datesSetup();
    $in = datesBoatTrip($setup, TransportDirection::In);
    $out = datesBoatTrip($setup, TransportDirection::Out);
    TransportRun::factory()->forDeparture($in->boatDeparture)->create(['date' => today()->addDays(2)->toDateString(), 'leaves_at' => '10:00:00', 'arrives_at' => '10:45:00']);

    expect(changeDates($setup, arrival: today()->addDays(2))->isRefused())->toBeFalse();

    expect($in->refresh()->transport_run_id)->toBeNull()
        ->and($in->ticked_at)->toBeNull()
        ->and($setup['unit']->refresh()->arrival_time)->toBe('10:45:00')
        ->and($out->refresh()->transport_run_id)->not->toBeNull()
        ->and($out->ticked_at)->not->toBeNull();
});

test('shortening the stay moves the Boat out trip to the main sailing of the new date', function () {
    $setup = datesSetup();
    $out = datesBoatTrip($setup, TransportDirection::Out);
    $setup['unit']->forceFill(['departure_time' => '08:30:00'])->save();

    expect(changeDates($setup, departure: today()->addDays(3))->isRefused())->toBeFalse();

    expect($out->refresh()->transport_run_id)->toBeNull()
        ->and($out->ticked_at)->toBeNull()
        ->and($setup['unit']->refresh()->departure_time)->toBe('08:00:00');
});

test('the early departure Action moves the Boat out trip with the new date, and a charter trip keeps its typed time', function () {
    $setup = datesSetup();
    $out = datesBoatTrip($setup, TransportDirection::Out);
    $setup['unit']->forceFill(['departure_time' => '11:30:00'])->save();

    $result = app(ProcessEarlyDeparture::class)($setup['actor'], $setup['unit'], today()->addDays(3)->toImmutable(), applyPolicy: false);

    expect($result->isRefused())->toBeFalse()
        ->and($out->refresh()->transport_run_id)->toBeNull()
        ->and($setup['unit']->refresh()->departure_time)->toBe('08:00:00');

    $out->forceFill(['charge_type' => TransportChargeType::Private, 'transport_departure_id' => null])->save();
    $setup['unit']->forceFill(['departure_time' => '11:30:00'])->save();

    app(ProcessEarlyDeparture::class)($setup['actor'], $setup['unit'], today()->addDays(2)->toImmutable(), applyPolicy: false);

    expect($setup['unit']->refresh()->departure_time)->toBe('11:30:00');
});
