<?php

use App\Actions\ExtraBeds\AssignExtraBed;
use App\Actions\ExtraBeds\UnitExtraBedResult;
use App\Data\ExtraBeds\NewUnitExtraBedData;
use App\Features\ExtraBeds;
use App\Models\ExtraBed;
use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

require_once __DIR__.'/StayChangeSetup.php';

/**
 * The stay change setup (business date 14 Oct 2026, Confirmed units from 15 to 18 Oct) with Extra beds on and a type
 * "Mattress" at 50.00 per night.
 *
 * @return array<string, mixed>
 */
function extraBedSetup(int $quantity = 3, int $units = 1): array
{
    $setup = followStaySetup($units);
    Feature::for($setup['property'])->activate(ExtraBeds::class);

    return [...$setup, 'type' => ExtraBed::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Mattress', 'quantity' => $quantity])];
}

/**
 * @param  array<string, mixed>  $setup
 */
function tryExtraBed(array $setup, ?ReservationUnit $unit = null, string $from = '2026-10-15', string $to = '2026-10-18', ?string $amount = '50.00', bool $addAdult = false, ?int $guestId = null): UnitExtraBedResult
{
    return app(AssignExtraBed::class)($setup['owner'], $unit ?? $setup['units'][0], new NewUnitExtraBedData(
        extraBedId: $setup['type']->id,
        startsOn: CarbonImmutable::parse($from),
        endsOn: CarbonImmutable::parse($to),
        unitAmount: $amount,
        unitGuestId: $guestId,
        addAdult: $addAdult,
        addChildAge: null,
    ));
}

/**
 * @param  array<string, mixed>  $setup
 */
function giveExtraBed(array $setup, ?ReservationUnit $unit = null, string $from = '2026-10-15', string $to = '2026-10-18', ?string $amount = '50.00', bool $addAdult = false): UnitExtraBed
{
    $result = tryExtraBed($setup, $unit, $from, $to, $amount, $addAdult);

    expect($result->refusal)->toBeNull();

    return $result->bed;
}

/**
 * The dates of the charge rows of a bed.
 *
 * @return list<string>
 */
function extraBedChargeDates(UnitExtraBed $bed): array
{
    return $bed->addOns()->orderBy('service_date')->get()->map(fn ($addOn): string => $addOn->service_date->toDateString())->all();
}
