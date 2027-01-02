<?php

namespace App\Data\Reservations;

use App\Data\Transportation\TransportLegData;
use App\Enums\StayType;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;

/**
 * One line of a new reservation: a room type and rate plan for a stay. A Bed room type sells `beds` units, one per bed.
 * `overrideTotal` is a decimal string, the stay total of one unit. `arrivalTime` and `departureTime` are `H:i`; when null,
 * `AddUnit` copies the first unit of the reservation, then the property times. A day use line has `stayType` DayUse and
 * `arrivalDate` equal to `departureDate`. It also has `startTime` (`H:i`), `hours` and `roomId`; the times of the unit come
 * from them, and `beds`, `overrideTotal` and `discountId` stay empty. A whole-dorm line has `wholeRoomId`: `beds` is that
 * dorm's active bed count and `overrideTotal` is the stay total of the whole dorm, split over its beds. `packageLeg` marks
 * one stay of a cross-property package: its `overrideTotal` is its share of the package price (0.00 at a partner lodge),
 * so a stay the plan's quote refuses, such as 2 nights of a 4-night package, is accepted. Only
 * `CreatePackageBooking` sets it. See docs/09-packages/04-cross-property-packages.md, and
 * docs/12-reservations/02-group-bookings.md and docs/12-reservations/03-bed-bookings.md.
 */
class NewUnitData extends Data
{
    /**
     * @param  list<int>  $childAges
     * @param  list<NewAddOnData>  $addOns
     * @param  list<int>  $declinedAutoAddOns  Auto-add charge item ids staff removed from this room on the booking form.
     * @param  list<TransportLegData>  $legs  The boat and road legs of this unit, set by `SetTransportLeg` in travel order inside the unit's transaction.
     * @param  array{of: string, parts: array<int, string>}|null  $packageParts  A package leg's price parts for the whole package, by part id: `PackagePriceQuote` priced it, not this stay's nights.
     */
    public function __construct(
        public int $roomTypeId,
        public int $ratePlanId,
        #[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d')]
        public CarbonImmutable $arrivalDate,
        #[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d')]
        public CarbonImmutable $departureDate,
        public int $adults,
        public array $childAges = [],
        public int $beds = 1,
        public ?int $discountId = null,
        public bool $lateArrivalExpected = false,
        public ?string $overrideTotal = null,
        public ?string $overrideReason = null,
        public ?string $restrictionOverrideReason = null,
        public array $addOns = [],
        public ?string $arrivalTime = null,
        public ?string $departureTime = null,
        public StayType $stayType = StayType::Overnight,
        public ?string $startTime = null,
        public ?int $hours = null,
        public ?int $roomId = null,
        public array $declinedAutoAddOns = [],
        public array $legs = [],
        public ?int $wholeRoomId = null,
        public bool $packageLeg = false,
        public ?array $packageParts = null,
        /** The company to check an agent plan with, when the reservation does not hold it: the agent of a trip at another lodge (`TripCompanyRates`). Never from a request. */
        public ?int $rateCompanyId = null,
    ) {}
}
