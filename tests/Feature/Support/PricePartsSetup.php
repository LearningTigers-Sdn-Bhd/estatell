<?php

use App\Actions\NightAudit\PostRoomCharges;
use App\Actions\Reservations\AddUnit;
use App\Data\Reservations\NewUnitData;
use App\Enums\PackageUnit;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\BookedPricePart;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\PackagePrice;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanPart;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Rates\RateQuote;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

require_once __DIR__.'/EventSetup.php';

/**
 * A price sheet with parts: a 1-night package at 1,853.02 an adult, of which 1,322.02 is other tours on a charge item
 * with no tax. Rooms carry 8% SST, exclusive. For 2 adults the hotel's own part is 1,062.00, SST 84.96, total 3,791.00.
 *
 * @return array{property: Property, owner: User, roomType: RoomType, plan: RatePlan, price: PackagePrice, part: RatePlanPart, item: ChargeItem, sst: Tax, roomCode: TransactionCode}
 */
function pricePartsSetup(int $nights = 1, string $amount = '1853.02', string $partAmount = '1322.02', PackageUnit $unit = PackageUnit::PerGuest, bool $bed = false, bool $inclusive = false): array
{
    ['property' => $property, 'owner' => $owner] = eventSetup();
    $roomCode = TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $property->id]);
    $sst = Tax::factory()->for($property)->create(['name' => 'SST', 'rate' => '8.00', 'is_inclusive' => $inclusive]);
    $sst->applicableTransactionCodes()->attach($roomCode);
    $roomType = $bed ? RoomType::factory()->bed()->for($property)->create() : RoomType::factory()->for($property)->create(['max_adults' => 6, 'max_children' => 4, 'base_occupancy' => 2]);
    Room::factory()->count(2)->for($property)->create(['room_type_id' => $roomType->id]);
    $plan = RatePlan::factory()->for($property)->package($unit, $nights)->create(['name' => 'Wildlife package']);
    $plan->roomTypes()->attach($roomType);
    $price = PackagePrice::factory()->for($plan)->create(['room_type_id' => $roomType->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-12-31', 'amount' => $amount]);
    $item = ChargeItem::factory()->for($property)->create(['name' => 'Tours by others']);
    $part = RatePlanPart::factory()->for($plan)->create(['charge_item_id' => $item->id, 'name' => 'Other tours']);
    $price->partAmounts()->create(['rate_plan_part_id' => $part->id, 'amount' => $partAmount]);

    return ['property' => $property, 'owner' => $owner, 'roomType' => $roomType, 'plan' => $plan, 'price' => $price, 'part' => $part, 'item' => $item, 'sst' => $sst, 'roomCode' => $roomCode];
}

/** @param list<int> $childAges */
function quotePriceParts(array $setup, int $adults = 2, array $childAges = [], ?RatePlan $plan = null, int $beds = 1): RateQuote
{
    $plan = ($plan ?? $setup['plan'])->fresh();
    $arrival = CarbonImmutable::parse('2026-10-14');

    return app(RateQuoteService::class)->quote(new RateQuoteRequest($plan, $setup['roomType']->fresh(), $arrival, $arrival->addDays($plan->fixed_nights), $adults, $childAges, $beds));
}

/**
 * A quote's price parts, for the whole stay, by name.
 *
 * @return array<string, string>
 */
function quotedParts(RateQuote $quote): array
{
    $sums = [];

    foreach ($quote->nights as $night) {
        foreach ($night->parts as $part) {
            $sums[$part->part->name] = (string) BigDecimal::of($sums[$part->part->name] ?? '0.00')->plus($part->amount->getAmount());
        }
    }

    return $sums;
}

/** @param list<int> $childAges */
function bookPriceParts(array $setup, int $adults = 2, array $childAges = [], ?string $overrideTotal = null, string $arrival = '2026-10-14'): ReservationUnit
{
    $from = CarbonImmutable::parse($arrival);
    $reservation = Reservation::factory()->create(['property_id' => $setup['property']->id, 'booker_guest_id' => Guest::factory()->create(['property_id' => $setup['property']->id, 'nationality_code' => 'MY'])->id]);
    $result = app(AddUnit::class)($setup['owner'], $reservation, new NewUnitData(
        roomTypeId: $setup['roomType']->id,
        ratePlanId: $setup['plan']->id,
        arrivalDate: $from,
        departureDate: $from->addDays((int) $setup['plan']->fixed_nights),
        adults: $adults,
        childAges: $childAges,
        overrideTotal: $overrideTotal,
        overrideReason: $overrideTotal === null ? null : 'Agreed price',
    ));

    expect($result->refusal)->toBeNull();

    return $result->unit->refresh();
}

/**
 * Check the unit in and charge its first `$nights` nights, each on its own business date.
 *
 * @return array{room: string, parts: array<string, string>, tax: string, total: string}
 */
function postPriceParts(array $setup, ReservationUnit $unit, ?int $nights = null): array
{
    $unit->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

    foreach ($unit->nights()->orderBy('date')->limit($nights ?? 99)->get() as $night) {
        BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => $night->date->toDateString()]);
        expect(app(PostRoomCharges::class)(null, $unit, $night->date->toImmutable())->refusal)->toBeNull();
    }

    return chargedPriceParts($setup, $unit);
}

/**
 * The unit's charges net of reversals.
 *
 * @return array{room: string, parts: array<string, string>, tax: string, total: string}
 */
function chargedPriceParts(array $setup, ReservationUnit $unit): array
{
    $lines = FolioLine::query()->whereHas('folio', fn ($folio) => $folio->where('reservation_id', $unit->reservation_id))->with('transactionCode')->orderBy('id')->get();
    $sum = fn ($rows): string => (string) $rows->reduce(fn (BigDecimal $total, FolioLine $line): BigDecimal => $total->plus($line->amount), BigDecimal::of('0.00'));
    $isTax = fn (FolioLine $line): bool => $line->transactionCode->kind === TransactionKind::Tax;

    return [
        'room' => $sum($lines->where('transaction_code_id', $setup['roomCode']->id)),
        'parts' => $lines->reject($isTax)->where('transaction_code_id', '!=', $setup['roomCode']->id)->groupBy('description')->map($sum)->filter(fn (string $amount): bool => $amount !== '0.00')->all(),
        'tax' => $sum($lines->filter($isTax)),
        'total' => $sum($lines),
    ];
}

/** @return list<array{0: string, 1: string}> The parts kept on the unit's nights, in date order: amount of amount. */
function bookedParts(ReservationUnit $unit): array
{
    return UnitNight::query()->where('reservation_unit_id', $unit->id)->orderBy('date')->with('priceParts')->get()
        ->flatMap(fn (UnitNight $night) => $night->priceParts->map(fn (BookedPricePart $part): array => [$part->amount, $part->of_amount]))->values()->all();
}
