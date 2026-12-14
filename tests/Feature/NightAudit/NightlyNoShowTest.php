<?php

use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\ChargeNoShowNights;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\NightAudit\PostMissedNights;
use App\Actions\NightAudit\RunNightAudit;
use App\Enums\MissedArrivalPolicy;
use App\Enums\OverdueDeparturePolicy;
use App\Enums\PolicyChargeMode;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Models\BusinessDate;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomRevenuePolicy;
use App\Models\RoomType;
use App\Models\TransactionCode;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * A live property trading on 2026-10-12 that marks missed arrivals as no-shows, with a 50% Nightly no-show policy and a
 * Confirmed unit in one room from 2026-10-12 to 2026-10-15 (three nights at 120.00).
 *
 * @return array{property: Property, unit: ReservationUnit, policy: RoomRevenuePolicy}
 */
function nightlyNoShowSetup(PolicyScope $scope = PolicyScope::Nightly): array
{
    test()->travelTo(now()->setDate(2026, 10, 13)->setTime(2, 0));
    $property = Property::factory()->live()->create();
    PropertySetting::factory()->for($property)->create([
        'missed_arrival_policy' => MissedArrivalPolicy::MarkNoShow,
        'overdue_departure_policy' => OverdueDeparturePolicy::Block,
    ]);
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => '2026-10-12']);
    TransactionCode::factory()->for($property)->system(SystemTransactionCode::RoomRevenue)->create();
    TransactionCode::factory()->for($property)->system(SystemTransactionCode::NoShowRevenue)->create();
    $policy = RoomRevenuePolicy::factory()->for($property)->percentage('50.00')->forCode(SystemTransactionCode::NoShowRevenue, $scope)->create();

    $roomType = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $roomType->id]);
    $plan = RatePlan::factory()->for($property)->create();
    $plan->roomTypes()->attach($roomType);
    $unit = ReservationUnit::factory()->for(Reservation::factory()->for($property))->withNights()->create([
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => '2026-10-12',
        'departure_date' => '2026-10-15',
    ]);
    $unit->nights()->update(['room_id' => $room->id, 'base_amount' => '120.00', 'amount' => '120.00']);

    return ['property' => $property, 'unit' => $unit, 'policy' => $policy];
}

/**
 * @return list<string> the service date and amount of each no-show fee line
 */
function noShowFeeLines(): array
{
    return FolioLine::query()->where('idempotency_key', 'like', 'no_show%')->whereNull('parent_line_id')->orderBy('service_date')->get()
        ->map(fn (FolioLine $line): string => $line->service_date?->toDateString().'/'.$line->amount)->all();
}

function auditNight(Property $property, string $nextDay): void
{
    test()->travelTo(CarbonImmutable::parse($nextDay)->setTime(2, 0));
    expect(app(RunNightAudit::class)($property)->isCompleted())->toBeTrue();
}

test('the audit charges the missed night and keeps the rest of the stay held', function () {
    $setup = nightlyNoShowSetup();

    auditNight($setup['property'], '2026-10-13');

    $unit = $setup['unit']->fresh();
    expect($unit->status)->toBe(UnitStatus::Confirmed)
        ->and($unit->nights()->where('no_show', true)->pluck('date')->map->toDateString()->all())->toBe(['2026-10-12'])
        ->and($unit->nights()->whereNull('room_id')->exists())->toBeFalse()
        ->and(noShowFeeLines())->toBe(['2026-10-12/60.00'])
        ->and(FolioLine::query()->where('idempotency_key', 'like', 'no_show_night:%')->value('description'))->toBe('No-show fee, night of 12 Oct 2026');
});

test('the last missed night marks the unit as a no-show with one fee per night', function () {
    $setup = nightlyNoShowSetup();

    auditNight($setup['property'], '2026-10-13');
    auditNight($setup['property'], '2026-10-14');
    auditNight($setup['property'], '2026-10-15');

    expect($setup['unit']->fresh()->status)->toBe(UnitStatus::NoShow)
        ->and(noShowFeeLines())->toBe(['2026-10-12/60.00', '2026-10-13/60.00', '2026-10-14/60.00']);
});

test('charging the missed nights twice writes nothing new', function () {
    $setup = nightlyNoShowSetup();
    $charge = fn () => app(ChargeNoShowNights::class)(null, $setup['unit'], $setup['policy'], CarbonImmutable::parse('2026-10-12'));

    $charge();
    $before = FolioLine::query()->count();
    $again = $charge();

    expect($again->lines)->toBe([])
        ->and(FolioLine::query()->count())->toBe($before);
});

test('a guest who arrives on night 2 is not charged the missed night again as a room night', function () {
    $setup = nightlyNoShowSetup();
    auditNight($setup['property'], '2026-10-13');

    $result = app(PostMissedNights::class)(User::factory()->for($setup['property'])->create(), $setup['unit']->fresh());

    expect($result->isRefused())->toBeFalse()
        ->and(FolioLine::query()->where('idempotency_key', 'like', 'night:%')->count())->toBe(0);
});

test('marking a no-show by hand charges the nights missed so far and releases the rest', function () {
    $setup = nightlyNoShowSetup();

    $result = app(MarkNoShow::class)(User::factory()->for($setup['property'])->create(), $setup['unit'], expectedFee: '60.00');

    expect($result->refusal)->toBeNull()
        ->and($setup['unit']->fresh()->status)->toBe(UnitStatus::NoShow)
        ->and(noShowFeeLines())->toBe(['2026-10-12/60.00']);
});

test('a whole stay policy still marks the no-show on the first missed night', function () {
    $setup = nightlyNoShowSetup(PolicyScope::WholeStay);

    auditNight($setup['property'], '2026-10-13');

    expect($setup['unit']->fresh()->status)->toBe(UnitStatus::NoShow)
        ->and(noShowFeeLines())->toBe(['2026-10-12/180.00']);
});

test('a free nightly policy keeps the stay held and posts nothing', function () {
    $setup = nightlyNoShowSetup();
    $setup['policy']->forceFill(['charge_mode' => PolicyChargeMode::Free, 'percent' => null, 'percent_basis' => null])->save();

    auditNight($setup['property'], '2026-10-13');

    expect($setup['unit']->fresh()->status)->toBe(UnitStatus::Confirmed)
        ->and($setup['unit']->nights()->where('no_show', true)->count())->toBe(1)
        ->and(noShowFeeLines())->toBe([]);
});

test('cancelling the rest of a held stay does not charge the missed night again', function () {
    $setup = nightlyNoShowSetup();
    TransactionCode::factory()->for($setup['property'])->system(SystemTransactionCode::CancellationRevenue)->create();
    RoomRevenuePolicy::factory()->for($setup['property'])->percentage('100.00')->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::WholeStay)->create();
    auditNight($setup['property'], '2026-10-13');

    $result = app(CancelUnit::class)(User::factory()->for($setup['property'])->create(), $setup['unit']->fresh());

    expect($result->refusal)->toBeNull()
        ->and(FolioLine::query()->where('idempotency_key', 'like', 'cancel:%')->whereNull('parent_line_id')->sole()->amount)->toBe('240.00');
});
