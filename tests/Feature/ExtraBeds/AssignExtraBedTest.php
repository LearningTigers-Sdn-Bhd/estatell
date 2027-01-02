<?php

use App\Actions\ExtraBeds\RemoveUnitExtraBed;
use App\Actions\ExtraBeds\UnitExtraBedResult;
use App\Actions\ExtraBeds\UpdateUnitExtraBed;
use App\Actions\NightAudit\PostScheduledAddOns;
use App\Enums\PricingBasis;
use App\Enums\UnitStatus;
use App\Models\BusinessDate;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\UnitExtraBed;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/ExtraBedSetup.php';

test('a bed is charged once per night of its own dates and logged', function () {
    $setup = extraBedSetup();

    $bed = giveExtraBed($setup, from: '2026-10-16', to: '2026-10-18', amount: '45.00');

    expect(extraBedChargeDates($bed))->toBe(['2026-10-16', '2026-10-17'])
        ->and($bed->addOns()->pluck('unit_amount')->unique()->all())->toBe(['45.00'])
        ->and(Activity::query()->where('event', 'reservation.extra_bed_assigned')->count())->toBe(1);
});

test('a free bed uses stock but writes no charge', function () {
    $setup = extraBedSetup(quantity: 1, units: 2);

    $bed = giveExtraBed($setup, amount: '0');

    expect(extraBedChargeDates($bed))->toBe([])
        ->and(tryExtraBed($setup, $setup['units'][1])->refusal)->toBe(UnitExtraBedResult::REFUSAL_FULL);
});

test('the last bed is refused with the full night, and is free again the night it is taken out', function () {
    $setup = extraBedSetup(quantity: 1, units: 2);
    giveExtraBed($setup, from: '2026-10-16', to: '2026-10-17');

    $refused = tryExtraBed($setup, $setup['units'][1]);

    expect($refused->refusal)->toBe(UnitExtraBedResult::REFUSAL_FULL)
        ->and($refused->detail)->toBe('2026-10-16')
        ->and($setup['units'][1]->extraBeds()->count())->toBe(0)
        ->and(tryExtraBed($setup, $setup['units'][1], '2026-10-17', '2026-10-18')->isRefused())->toBeFalse();
});

test('a cancelled room gives its bed back', function () {
    $setup = extraBedSetup(quantity: 1, units: 2);
    giveExtraBed($setup);
    $setup['units'][0]->forceFill(['status' => UnitStatus::Cancelled])->save();

    expect(tryExtraBed($setup, $setup['units'][1])->isRefused())->toBeFalse();
});

test('two beds in one room are charged separately', function () {
    $setup = extraBedSetup();
    giveExtraBed($setup);
    giveExtraBed($setup, amount: '20.00');

    expect($setup['units'][0]->addOns()->count())->toBe(6)
        ->and((float) $setup['units'][0]->addOns()->sum('unit_amount'))->toBe(210.0);
});

test('dates outside the stay, a closed room, a dorm bed, another guest and a type turned off are refused', function () {
    $setup = extraBedSetup(units: 2);
    [$unit, $closed] = $setup['units'];
    $closed->forceFill(['status' => UnitStatus::CheckedOut, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()])->save();
    $dorm = ReservationUnit::factory()->for($setup['reservation'])->create([
        'room_type_id' => RoomType::factory()->bed()->for($setup['property'])->create()->id,
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-18',
    ]);

    expect(tryExtraBed($setup, $unit, '2026-10-17', '2026-10-19')->refusal)->toBe(UnitExtraBedResult::REFUSAL_DATES_INVALID)
        ->and(tryExtraBed($setup, $closed)->refusal)->toBe(UnitExtraBedResult::REFUSAL_UNIT_NOT_OPEN)
        ->and(tryExtraBed($setup, $dorm)->refusal)->toBe(UnitExtraBedResult::REFUSAL_NOT_FOR_UNIT)
        ->and(tryExtraBed($setup, $unit, guestId: 999999)->refusal)->toBe(UnitExtraBedResult::REFUSAL_GUEST_NOT_IN_UNIT);

    $setup['type']->update(['active' => false]);

    expect(tryExtraBed($setup, $unit)->refusal)->toBe(UnitExtraBedResult::REFUSAL_NOT_FOUND)
        ->and(UnitExtraBed::query()->count())->toBe(0);
});

test('a bed takes one guest over the limit, and a per guest rate stays at the limit', function () {
    $setup = extraBedSetup();
    $setup['plan']->update(['pricing_basis' => PricingBasis::PerGuest]);
    $unit = $setup['units'][0];
    $unit->forceFill(['adults' => 2])->save();

    giveExtraBed($setup, addAdult: true);

    expect($unit->fresh()->adults)->toBe(3)
        ->and($unit->nights()->orderBy('date')->pluck('amount')->all())->toBe(['240.00', '240.00', '240.00']);
});

test('a bed the guests need is not removed until the guests change', function () {
    $setup = extraBedSetup();
    $setup['units'][0]->forceFill(['adults' => 2])->save();
    $bed = giveExtraBed($setup, addAdult: true);

    expect(app(RemoveUnitExtraBed::class)($setup['owner'], $bed)->refusal)->toBe(UnitExtraBedResult::REFUSAL_GUESTS_NEED_BED);

    $setup['units'][0]->refresh()->forceFill(['adults' => 2])->save();

    expect(app(RemoveUnitExtraBed::class)($setup['owner'], $bed)->isRefused())->toBeFalse()
        ->and($setup['units'][0]->addOns()->count())->toBe(0)
        ->and(UnitExtraBed::query()->count())->toBe(0);
});

test('a change checks only the new nights and gives the new price to nights not charged', function () {
    $setup = extraBedSetup(quantity: 1, units: 2);
    $bed = giveExtraBed($setup, from: '2026-10-15', to: '2026-10-16');
    giveExtraBed($setup, $setup['units'][1], '2026-10-17', '2026-10-18');
    $change = fn (string $to): UnitExtraBedResult => app(UpdateUnitExtraBed::class)($setup['owner'], $bed, CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse($to), '30.00', null);

    expect($change('2026-10-18')->detail)->toBe('2026-10-17')
        ->and($change('2026-10-17')->isRefused())->toBeFalse()
        ->and(extraBedChargeDates($bed))->toBe(['2026-10-15', '2026-10-16'])
        ->and($bed->addOns()->pluck('unit_amount')->unique()->all())->toBe(['30.00']);
});

test('the night audit charges a night once, also after the type is turned off, and a charged night stays', function () {
    $setup = extraBedSetup();
    $bed = giveExtraBed($setup);
    $setup['units'][0]->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();
    $setup['type']->update(['active' => false]);
    $setup['type']->chargeItem->update(['active' => false]);
    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => '2026-10-15']);
    $post = fn (): array => app(PostScheduledAddOns::class)(null, $setup['property'], CarbonImmutable::parse('2026-10-15'));

    $results = $post();
    $lines = FolioLine::query()->count();

    expect($results)->toHaveCount(1)
        ->and(array_values($results)[0]->refusal)->toBeNull()
        ->and($post())->toBe([])
        ->and(FolioLine::query()->count())->toBe($lines);

    $removed = app(RemoveUnitExtraBed::class)($setup['owner'], $bed);

    expect($removed->isRefused())->toBeFalse()
        ->and($bed->fresh()->ends_on->toDateString())->toBe('2026-10-16')
        ->and(extraBedChargeDates($bed))->toBe(['2026-10-15']);
});
