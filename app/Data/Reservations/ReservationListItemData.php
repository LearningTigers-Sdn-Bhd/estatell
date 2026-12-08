<?php

namespace App\Data\Reservations;

use App\Data\Packages\ReservationPackageTagData;
use App\Data\Property\CurrencyData;
use App\Data\Shared\BadgeData;
use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use App\Enums\StayType;
use App\Enums\Tone;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Services\Meals\MealPlanLabel;
use App\Services\Reservations\ReservationGroups;
use App\Services\Reservations\StayLabel;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One card or row of the reservations list. Expects the list query of `ReservationDirectory`: the `booker` and
 * `units.roomType` relations and the aggregate columns (`first_arrival`, `last_departure`, `live_units`, `all_units`,
 * `adults`, `children`, `stay_total`, `paid`, `billed`, `balance`) and the relations it loads. The fields the property can hide
 * (`marketSegment`, `salesPerson`, `company`, `mealPlan` and the remarks) are always sent; the page shows the visible ones. Dates, counts and the total come from units that hold
 * inventory. `paid` (real payments), `billedToCompany` (the DIRECT_BILL line of a folio settled to the city ledger) and `balance` come from the folios that are not Voided, and are 0.00 while the reservation has none. `depositHeld` is set when the balance is below 0.
 *
 * A room row (a list grouped by a room field) is the reservation with one of its units: the dates, guests, room, type, meals and status are the unit's.
 * Its money shows on the topmost row of the reservation; `billedTo` is the reference on the others. `rowKey` is unique in the list.
 */
class ReservationListItemData extends Data
{
    /**
     * @param  list<string>  $roomTypes  Room types as "N× name".
     * @param  list<string>  $meals  The meals of every unit's rate plan, each once, for the pills of List view. `mealPlan` is the text on cards.
     */
    public function __construct(
        public string $rowKey,
        public int $id,
        public string $reference,
        public string $title,
        public string $bookerName,
        public ?int $bookerId,
        public bool $isGroup,
        public bool $isVip,
        public bool $isBlacklisted,
        public bool $isRepeat,
        public bool $isCancelled,
        public BadgeData $status,
        public BookingSourceBadgeData $source,
        public ?string $externalReference,
        public int $unitCount,
        public int $adults,
        public int $children,
        public ?string $firstArrival,
        public ?string $lastDeparture,
        public int $nights,
        public StayType $stayType,
        public ?string $stayLabel,
        public array $roomTypes,
        public string $bookedOn,
        public string $total,
        public string $paid,
        public string $billedToCompany,
        public string $balance,
        public ?string $billedTo,
        public ?BadgeData $depositHeld,
        public ReservationRoomBoxData $roomBox,
        public ?string $boatIn,
        public ?string $boatOut,
        public ?string $dietary,
        public ?ReservationPackageTagData $package,
        public ?string $marketSegment,
        public ?string $salesPerson,
        public ?string $company,
        public ?string $mealPlan,
        public array $meals,
        public ?string $housekeepingRemarks,
        public ?string $packageRemarks,
        public ?string $paymentRemarks,
        public ?string $propertyCode = null,
        public ?string $propertyName = null,
        public ?CurrencyData $currency = null,
    ) {}

    /**
     * @param  bool  $canViewGuest  Whether the user may open the booker's guest page. Without it the id is left out.
     * @param  array{in: string, out: string}|null  $boat  The boat text for the card, or null to leave the boat line out.
     * @param  ReservationPackageTagData|null  $package  The package line, or null when the reservation is not part of a package.
     * @param  ReservationUnit|null  $unit  The unit of a room row, or null for a row of the whole reservation.
     */
    public static function fromModel(Reservation $reservation, ReservationRoomBoxData $roomBox, bool $isRepeat, bool $canViewGuest, ?array $boat = null, ?ReservationPackageTagData $package = null, ?ReservationUnit $unit = null): self
    {
        $booker = $reservation->booker;
        $liveUnits = (int) $reservation->getAttribute('live_units');
        $unitCount = $liveUnits > 0 ? $liveUnits : (int) $reservation->getAttribute('all_units');
        $counted = $unit !== null
            ? $reservation->units->where('id', $unit->id)
            : $reservation->units->filter(fn (ReservationUnit $one): bool => $liveUnits === 0 || $one->status->holdsInventory());
        $balance = (string) $reservation->getAttribute('balance');
        $firstArrival = $unit?->arrival_date->toDateString() ?? $reservation->getAttribute('first_arrival');
        $mealPlans = app(MealPlanLabel::class);
        $remark = fn (RemarkKind $kind): ?string => $reservation->remarks
            ->first(fn (ReservationRemark $remark): bool => $remark->kind === $kind && $remark->body !== '')?->body;
        $lastDeparture = $unit?->departure_date->toDateString() ?? $reservation->getAttribute('last_departure');

        return new self(
            rowKey: app(ReservationGroups::class)->rowKey($reservation),
            id: $reservation->id,
            reference: $reservation->reference,
            title: $reservation->group_name ?? $booker->full_name,
            bookerName: $booker->full_name,
            bookerId: $canViewGuest ? $booker->id : null,
            isGroup: $unitCount > 1,
            isVip: $booker->is_vip,
            isBlacklisted: $booker->blacklisted_at !== null,
            isRepeat: $isRepeat,
            isCancelled: $reservation->status === ReservationStatus::Cancelled,
            status: $unit === null ? BadgeData::fromReservationStatus($reservation->status) : BadgeData::fromUnitStatus($unit->status),
            source: BookingSourceBadgeData::fromModel($reservation->bookingSource),
            externalReference: $reservation->external_reference,
            unitCount: $unit === null ? $unitCount : 1,
            adults: $unit->adults ?? (int) $reservation->getAttribute('adults'),
            children: $unit->children ?? (int) $reservation->getAttribute('children'),
            firstArrival: $firstArrival,
            lastDeparture: $lastDeparture,
            nights: $firstArrival === null ? 0 : (int) CarbonImmutable::parse($firstArrival)->diffInDays(CarbonImmutable::parse($lastDeparture)),
            stayType: $counted->first()->stay_type ?? StayType::Overnight,
            stayLabel: app(StayLabel::class)->forUnits($counted),
            roomTypes: $unit !== null ? [(string) $reservation->getAttribute('row_room_type')] : array_values($counted->countBy(fn (ReservationUnit $unit): string => $unit->roomType->name)
                ->map(fn (int $count, string $name): string => __(':count× :name', ['count' => $count, 'name' => $name]))
                ->values()
                ->all()),
            bookedOn: $reservation->created_at->toDateString(),
            total: BigDecimal::of((string) $reservation->getAttribute('stay_total'))->toScale(2)->__toString(),
            paid: (string) $reservation->getAttribute('paid'),
            billedToCompany: (string) $reservation->getAttribute('billed'),
            balance: $balance,
            billedTo: $unit === null || $reservation->getAttribute('is_first_row') ? null : $reservation->reference,
            depositHeld: BigDecimal::of($balance)->isNegative() ? new BadgeData('deposit_held', __('Deposit held'), Tone::Info) : null,
            roomBox: $roomBox,
            boatIn: $boat['in'] ?? null,
            boatOut: $boat['out'] ?? null,
            dietary: $remark(RemarkKind::Dietary),
            package: $package,
            marketSegment: $reservation->marketSegment?->name,
            salesPerson: $reservation->salesPerson?->name,
            company: $reservation->company?->name,
            mealPlan: $counted->map(fn (ReservationUnit $unit): ?string => $mealPlans->forRatePlan($unit->ratePlan))->filter()->unique()->implode('; ') ?: null,
            meals: $mealPlans->names($counted->toBase()->map(fn (ReservationUnit $unit): ?RatePlan => $unit->ratePlan)),
            housekeepingRemarks: $remark(RemarkKind::Housekeeping),
            packageRemarks: $remark(RemarkKind::Package),
            paymentRemarks: $remark(RemarkKind::Payment),
        );
    }

    /**
     * The row on Group › Reservations: its property and currency. Where the role there does not show guests
     * (`$showsGuests` false), the booker's name goes and a title that was the name becomes the reference.
     * See docs/12-reservations/18-list-views.md#phase-5-group-mode.
     */
    public function inGroup(Property $property, bool $showsGuests): self
    {
        $row = clone $this;
        $row->propertyCode = $property->code;
        $row->propertyName = $property->name;
        $row->currency = $property->settings === null ? null : CurrencyData::fromCurrency($property->settings->currency);

        if (! $showsGuests) {
            $row->title = $row->title === $row->bookerName ? $row->reference : $row->title;
            $row->bookerName = '';
            $row->bookerId = null;
        }

        return $row;
    }
}
