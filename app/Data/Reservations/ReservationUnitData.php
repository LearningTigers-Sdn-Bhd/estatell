<?php

namespace App\Data\Reservations;

use App\Data\Boats\UnitBoatTripData;
use App\Data\Shared\BadgeData;
use App\Enums\StayType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\ReservationUnit;
use App\Models\ReservationUnitChild;
use App\Models\UnitNight;
use App\Models\UnitTransportLeg;
use App\Services\Folio\UnitStayAmounts;
use App\Services\Reservations\StayLabel;
use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;

/**
 * The unit panel of the Units tab. Expects `roomType`, `ratePlan`, `childAges`, `guests.guest` and `nights` with their
 * `room`, `bed` and `ratePlan` to be loaded. `assigned` lists the distinct rooms or beds of the nights, and
 * `allNightsAssigned` says whether every night has one. A day use unit has no nights: its `assigned` is its room, `total` is its block
 * price and `stayLabel` reads "Day use · 4h" (`nightCount` is 0); an overnight unit has no `stayLabel`. `actions` is the unit ⋯ menu the user may use.
 * `canChangePrice` shows Change price on the night table, and `chargedNightIds` marks the nights already charged.
 * `boatIn` and `boatOut` are the boat trips, read when `boatTrips` is loaded (otherwise null), and `canSetBoatIn` and
 * `canSetBoatOut` say whether the unit panel shows Change for them. `hasPriceOverride` shows the price override note,
 * with `priceOverrideReason` when one was given. `canChangeGuests` shows Change on the Guests row.
 * `taxWaivers` lists the taxes the unit is not charged, and `taxWaiverForm` feeds the Taxes paid elsewhere Dialog (null
 * when the user may not waive taxes). `notes` and `remarks` are the unit's own, apart from the booking's, and
 * `canEditRemarks` shows Edit on them. `taxAmounts` turns the Amount column into one without and one with percentage
 * taxes. It is null when no such tax applies, and when the caller sends no `$stayAmounts` (only the Units tab does).
 */
class ReservationUnitData extends Data
{
    /**
     * @param  list<int>  $childAges
     * @param  list<string>  $assigned
     * @param  list<ReservationNightData>  $nights
     * @param  list<UnitActionData>  $actions
     * @param  list<UnitTaxWaiverData>  $taxWaivers
     * @param  list<ReservationRemarkData>  $remarks
     */
    public function __construct(
        public int $id,
        public string $roomType,
        public string $ratePlan,
        public BadgeData $status,
        public string $arrival,
        public string $departure,
        public string $arrivalTime,
        public string $departureTime,
        public StayType $stayType,
        public ?string $stayLabel,
        public int $nightCount,
        public int $adults,
        public int $children,
        public array $childAges,
        public array $assigned,
        public bool $allNightsAssigned,
        public ?string $primaryGuest,
        public ?int $primaryGuestId,
        public string $total,
        public array $nights,
        public ?string $priceOverrideReason,
        public ?string $priceOverrideBy,
        public array $actions,
        public bool $canChangePrice,
        public ?UnitBoatTripData $boatIn = null,
        public ?UnitBoatTripData $boatOut = null,
        public bool $canSetBoatIn = false,
        public bool $canSetBoatOut = false,
        public ?string $transferIn = null,
        public ?string $transferOut = null,
        public bool $hasPriceOverride = false,
        public bool $canChangeGuests = false,
        public array $taxWaivers = [],
        public ?UnitTaxWaiverFormData $taxWaiverForm = null,
        public ?string $notes = null,
        public array $remarks = [],
        public bool $canEditRemarks = false,
        public ?UnitTaxAmountsData $taxAmounts = null,
    ) {}

    /**
     * @param  list<UnitActionData>  $actions
     * @param  list<int>  $chargedNightIds
     */
    public static function fromModel(ReservationUnit $unit, bool $canViewGuest, ?string $overrideReason, ?string $overrideBy, array $actions = [], bool $canChangePrice = false, array $chargedNightIds = [], bool $canSetBoatIn = false, bool $canSetBoatOut = false, bool $hasPriceOverride = false, bool $canChangeGuests = false, ?UnitTaxWaiverFormData $taxWaiverForm = null, bool $canEditRemarks = false, ?UnitStayAmounts $stayAmounts = null): self
    {
        $isDayUse = $unit->stay_type === StayType::DayUse;
        $trips = $unit->relationLoaded('boatTrips') ? $unit->boatTrips : collect();
        $dayUse = $isDayUse ? $unit->loadMissing('dayUse.room')->dayUse : null;
        $nights = $unit->nights->sortBy('date')->values();
        $assigned = $isDayUse
            ? collect([$dayUse?->room?->number])
            : $nights->map(fn (UnitNight $night): ?string => $night->room->number ?? $night->bed?->label);
        $primary = $unit->guests->firstWhere('is_primary', true)?->guest;
        $taxAmounts = UnitTaxAmountsData::fromAmounts($stayAmounts);

        return new self(
            id: $unit->id,
            roomType: $unit->whole_room_id === null ? $unit->roomType->name : __(':type · Whole dorm :room', ['type' => $unit->roomType->name, 'room' => $unit->loadMissing('wholeRoom')->wholeRoom?->number]),
            ratePlan: app(StayLabel::class)->planForUnit($unit),
            status: BadgeData::fromUnitStatus($unit->status),
            arrival: $unit->arrival_date->toDateString(),
            departure: $unit->departure_date->toDateString(),
            arrivalTime: substr($unit->arrival_time, 0, 5),
            departureTime: substr($unit->departure_time, 0, 5),
            stayType: $unit->stay_type,
            stayLabel: app(StayLabel::class)->forUnit($unit),
            nightCount: $nights->count(),
            adults: $unit->adults,
            children: $unit->children,
            childAges: array_values($unit->childAges->map(fn (ReservationUnitChild $child): int => $child->age)->sort()->all()),
            assigned: array_values($assigned->filter()->unique()->all()),
            allNightsAssigned: ($isDayUse || $nights->isNotEmpty()) && $assigned->every(fn (?string $value): bool => $value !== null),
            primaryGuest: $primary?->full_name,
            primaryGuestId: $canViewGuest ? $primary?->id : null,
            total: $nights->reduce(fn (BigDecimal $sum, UnitNight $night): BigDecimal => $sum->plus($night->amount), BigDecimal::of($dayUse->amount ?? '0'))->toScale(2)->__toString(),
            nights: array_values($nights->map(fn (UnitNight $night): ReservationNightData => ReservationNightData::fromModel($night, in_array($night->id, $chargedNightIds, true), $taxAmounts === null ? null : ($stayAmounts->nights[$night->id] ?? null)))->all()),
            priceOverrideReason: $overrideReason,
            priceOverrideBy: $overrideBy,
            actions: $actions,
            canChangePrice: $canChangePrice,
            boatIn: $isDayUse ? null : UnitBoatTripData::forDirection($trips, TransportDirection::In, $unit),
            boatOut: $isDayUse ? null : UnitBoatTripData::forDirection($trips, TransportDirection::Out, $unit),
            canSetBoatIn: $canSetBoatIn,
            canSetBoatOut: $canSetBoatOut,
            transferIn: self::transferShort($unit, TransportDirection::In),
            transferOut: self::transferShort($unit, TransportDirection::Out),
            hasPriceOverride: $hasPriceOverride,
            canChangeGuests: $canChangeGuests,
            taxWaivers: array_values($unit->loadMissing('taxWaivers.tax')->taxWaivers->sortBy('tax_id')->map(UnitTaxWaiverData::fromModel(...))->all()),
            taxWaiverForm: $taxWaiverForm,
            notes: $unit->notes,
            remarks: ReservationRemarkData::inOrder($unit->loadMissing('remarks')->remarks),
            canEditRemarks: $canEditRemarks,
            taxAmounts: $taxAmounts,
        );
    }

    /**
     * The inline text of a road leg on the Units tab, "10:30 Shared", or "10:30 Shared · 2 parts" for a transfer in parts
     * (the first part's time and type), or null when the unit has none or its transfers were not loaded (Land transfers
     * off).
     */
    private static function transferShort(ReservationUnit $unit, TransportDirection $direction): ?string
    {
        if (! $unit->relationLoaded('transfers')) {
            return null;
        }

        $parts = $unit->transfers->filter(fn (UnitTransportLeg $leg): bool => $leg->direction === $direction)->sortBy('part');
        $leg = $parts->first();

        if ($leg === null) {
            return null;
        }

        $text = substr((string) $leg->pickup_time, 0, 5).' '.$leg->charge_type->label(TransportMode::Road);

        return $parts->count() > 1 ? $text.' · '.__(':count parts', ['count' => $parts->count()]) : $text;
    }
}
