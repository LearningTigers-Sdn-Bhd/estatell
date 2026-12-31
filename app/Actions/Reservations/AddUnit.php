<?php

namespace App\Actions\Reservations;

use App\Actions\Folio\SyncRoutingRules;
use App\Actions\Packages\SaveNightPriceParts;
use App\Actions\Transportation\SetTransportLeg;
use App\Actions\Transportation\SetTransportLegs;
use App\Data\Reservations\NewUnitData;
use App\Data\Transportation\TransportLegData;
use App\Enums\BookingSourceType;
use App\Enums\CompanyAccess;
use App\Enums\DiscountScope;
use App\Enums\PermissionEnum;
use App\Enums\PricingBasis;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Events\ReservationChanged;
use App\Models\Discount;
use App\Models\RatePlan;
use App\Models\RatePlanPart;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use App\Services\Rates\CompanyRateAccess;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\Pricing\PackagePriceParts;
use App\Services\Rates\Pricing\PackagePricing;
use App\Services\Rates\Pricing\QuoteRefused;
use App\Services\Rates\Pricing\StayPricePart;
use App\Services\Rates\PricingBasisLock;
use App\Services\Rates\QuoteParty;
use App\Services\Rates\RateQuote;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AddUnit
{
    public function __construct(
        private RestrictionCheck $restrictionCheck,
        private AvailabilityService $availability,
        private RateQuoteService $rateQuoteService,
        private SyncReservationStatus $syncReservationStatus,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private AddUnitAddOn $addUnitAddOn,
        private LogDeclinedAutoAddOns $logDeclinedAutoAddOns,
        private SyncRoutingRules $syncRoutingRules,
        private AddDayUseUnit $addDayUseUnit,
        private PackagePricing $packagePricing,
        private SetTransportLeg $setLeg,
        private CompanyRateAccess $companyRateAccess,
        private PricingBasisLock $pricingBasisLock,
        private PackagePriceParts $packagePriceParts,
        private SaveNightPriceParts $saveNightPriceParts,
    ) {}

    /**
     * Add exactly one unit (one room or one bed) to a reservation and ignore `beds`. Callers loop for bed lines.
     *
     * The room type row is locked before the availability check, so two staff cannot sell the last unit together.
     * Every check runs before the first write, so a refusal writes and logs nothing. `$lineIndex` is the index of
     * the line in the request, and comes back on a refusal. A Cancelled or Completed reservation is refused first. A day use line (`$data->stayType`) goes to `AddDayUseUnit`; a reservation is all overnight or all day use. Only
     * `$fromChannel` (booking ingestion) skips the arrival date, restriction and availability checks, and accepts a stay the rate quote refuses when `overrideTotal` is set: its nights then carry no calculated price and the override total is spread over them. A `packageLeg` line is accepted the same way, with every other check kept. `$party` is the whole booking on the plan (`CreateReservation` passes it), which picks a package's pax tier; null is the unit's own guests. `$allowPastArrival` (only `CreatePastStay` passes it) skips the arrival date check and the restriction check for a stay that began before the business date; availability is still checked. An add-on refusal rolls back the unit and comes back with the line index. Last, `SyncRoutingRules` makes the billing mode rules match the new unit count, and the result names units whose posted room lines stay on their folio. See docs/12-reservations/02-group-bookings.md.
     */
    public function __invoke(?User $actor, Reservation $reservation, NewUnitData $data, int $lineIndex = 0, bool $fromChannel = false, bool $allowPastArrival = false, ?int $roomCount = null, ?QuoteParty $party = null): ReservationResult
    {
        try {
            return DB::transaction(fn (): ReservationResult => $this->add($actor, $reservation, $data, $lineIndex, $fromChannel, $allowPastArrival, $roomCount, $party));
        } catch (ReservationRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * @throws ReservationRefused when an add-on is refused after the unit was written, so the transaction rolls back
     */
    private function add(?User $actor, Reservation $reservation, NewUnitData $data, int $lineIndex, bool $fromChannel, bool $allowPastArrival, ?int $roomCount, ?QuoteParty $party): ReservationResult
    {
        $refuse = fn (string $code, $date = null, ?string $detail = null): ReservationResult => ReservationResult::refused($code, $lineIndex, $date, $detail);

        $status = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->value('status');

        if (in_array($status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true)) {
            return $refuse(ReservationResult::REFUSAL_RESERVATION_CLOSED);
        }

        if ($reservation->units()->where('stay_type', '<>', $data->stayType->value)->exists()) {
            return $refuse(ReservationResult::REFUSAL_STAY_TYPE_MISMATCH);
        }

        $roomType = RoomType::query()
            ->where('property_id', $reservation->property_id)
            ->active()
            ->lockForUpdate()
            ->find($data->roomTypeId);
        $ratePlan = RatePlan::query()->where('property_id', $reservation->property_id)->find($data->ratePlanId);

        if ($roomType === null || $ratePlan === null) {
            return $refuse(ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND);
        }

        if (! $ratePlan->roomTypes()->whereKey($roomType->id)->exists()) {
            return $refuse(ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED);
        }

        if ($data->stayType === StayType::DayUse) {
            // No staff member is acting only for the Concierge page, which sells day use to a guest as a walk-in.
            if ($actor === null && $reservation->bookingSource->type !== BookingSourceType::WalkIn) {
                return $refuse(ReservationResult::REFUSAL_INVALID_STAY);
            }

            return ($this->addDayUseUnit)($actor, $reservation, $data, $roomType, $ratePlan, $lineIndex, $fromChannel, fn (): bool => $this->canOverrideRestrictions($actor, $reservation), $allowPastArrival);
        }

        if ($ratePlan->pricing_basis === PricingBasis::DayUse) {
            return $refuse(RateQuote::REFUSAL_PLAN_NOT_NIGHTLY);
        }

        if (! $fromChannel && $ratePlan->company_access !== CompanyAccess::Everyone) {
            $companyId = $data->rateCompanyId ?? Reservation::query()->whereKey($reservation->id)->value('company_id');

            if (! $this->companyRateAccess->deskAllows($ratePlan, $companyId)) {
                return $refuse(ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY);
            }
        }

        if (! $fromChannel && ($ratePlan->min_rooms !== null || $ratePlan->max_rooms !== null) && $roomType->sell_unit === SellUnit::Room) {
            $rooms = $roomCount ?? $this->roomsAfterAdding($reservation);

            if ($ratePlan->min_rooms !== null && $rooms < $ratePlan->min_rooms) {
                return $refuse(ReservationResult::REFUSAL_ROOMS_BELOW_MIN);
            }

            if ($ratePlan->max_rooms !== null && $rooms > $ratePlan->max_rooms) {
                return $refuse(ReservationResult::REFUSAL_ROOMS_ABOVE_MAX);
            }
        }

        $arrival = $data->arrivalDate->startOfDay();
        $departure = $data->departureDate->startOfDay();

        if ($departure->lte($arrival)) {
            return $refuse(ReservationResult::REFUSAL_INVALID_STAY);
        }

        $property = $reservation->property;

        $today = $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);

        if (! $fromChannel && ! $allowPastArrival) {
            if ($arrival->lt($today)) {
                return $refuse(ReservationResult::REFUSAL_ARRIVAL_IN_PAST);
            }
        }

        if ($data->adults < 1 && ! $this->rateQuoteService->isChildBed($roomType, $data->adults, $data->childAges)) {
            return $refuse(ReservationResult::REFUSAL_ADULTS_REQUIRED);
        }

        if (array_any($data->childAges, fn (int $age): bool => $age < 0 || $age > 17)) {
            return $refuse(ReservationResult::REFUSAL_CHILD_AGE_INVALID);
        }

        if ($data->discountId !== null && ! $this->isRoomOnlyDiscountOf($reservation, $data->discountId)) {
            return $refuse(ReservationResult::REFUSAL_DISCOUNT_NOT_ALLOWED);
        }

        $restrictionOverride = null;

        if (! $fromChannel && ! ($allowPastArrival && $arrival->lt($today))) {
            $violations = $this->restrictionCheck->violations($ratePlan->id, $roomType->id, $arrival, $departure);

            if ($violations !== []) {
                $reason = trim((string) $data->restrictionOverrideReason);

                if ($reason === '') {
                    return $refuse(ReservationResult::REFUSAL_RESTRICTED);
                }

                if (! $this->canOverrideRestrictions($actor, $reservation)) {
                    return $refuse(ReservationResult::REFUSAL_RESTRICTION_OVERRIDE_NOT_ALLOWED);
                }

                $restrictionOverride = ['reason' => $reason, 'violations' => $violations];
            }

            $soldOut = array_find(
                $this->availability->nights($roomType, $arrival, $departure),
                fn (NightAvailability $night): bool => $night->available < 1,
            );

            if ($soldOut !== null) {
                return $refuse(ReservationResult::REFUSAL_NOT_AVAILABLE, $soldOut->date);
            }
        }

        $overrideTotal = null;

        if ($data->overrideTotal !== null && preg_match('/^\d+(\.\d{1,2})?$/', $data->overrideTotal) !== 1) {
            return $refuse(ReservationResult::REFUSAL_OVERRIDE_INVALID);
        }

        $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
            $ratePlan,
            $roomType,
            $arrival,
            $departure,
            $data->adults,
            $data->childAges,
            1,
            $party,
            $reservation->id,
        ));

        $unpricedChannelStay = ($fromChannel || $data->packageLeg) && $data->overrideTotal !== null && $quote->isRefused();

        if ($quote->isRefused() && ! $unpricedChannelStay) {
            return $refuse((string) $quote->refusal, $quote->refusalDate, $quote->refusalDetail);
        }

        $nightDates = $unpricedChannelStay ? $this->stayDates($arrival, $departure) : array_map(fn (NightPrice $night): string => $night->date->toDateString(), $quote->nights);

        if ($data->overrideTotal !== null) {
            $overrideTotal = Money::of($data->overrideTotal, $unpricedChannelStay ? $property->settings->currency : $quote->total->getCurrency());
        }

        try {
            $overrides = $overrideTotal === null ? null : ($ratePlan->pricing_basis === PricingBasis::Package && ! $unpricedChannelStay
                ? $this->packagePricing->spreadByInclusions($overrideTotal, array_map(fn (int $index): bool => $index === 0, array_keys($quote->nights)), $ratePlan->inclusions, $data->adults + count($data->childAges))
                : $this->spread($overrideTotal, count($nightDates)));
        } catch (QuoteRefused $refused) {
            return $refuse($refused->reason);
        }

        $firstUnit = $reservation->units()->oldest('id')->first(['arrival_time', 'departure_time']);

        $unit = $reservation->units()->make([
            'room_type_id' => $roomType->id,
            'rate_plan_id' => $ratePlan->id,
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'arrival_time' => $data->arrivalTime ?? $firstUnit->arrival_time ?? $property->settings->check_in_time ?? '15:00',
            'departure_time' => $data->departureTime ?? $firstUnit->departure_time ?? $property->settings->check_out_time ?? '11:00',
            'adults' => $data->adults,
            'children' => count($data->childAges),
            'discount_id' => $data->discountId,
            'late_arrival_expected' => $data->lateArrivalExpected,
        ]);
        $unit->forceFill(['property_id' => $reservation->property_id, 'status' => UnitStatus::Confirmed])->save();

        if ($this->pricingBasisLock->changedSince($ratePlan)) {
            throw new ReservationRefused($refuse(ReservationResult::REFUSAL_RATE_PLAN_CHANGED));
        }

        event(ReservationChanged::forUnit($unit));

        $nights = $unit->nights()->createMany($unpricedChannelStay
            ? array_map(
                fn (string $date, int $index): array => [
                    'date' => $date,
                    'rate_plan_id' => $ratePlan->id,
                    'base_amount' => '0.00',
                    'extra_amount' => '0.00',
                    'supplement_amount' => '0.00',
                    'discount_amount' => '0.00',
                    'override_amount' => (string) $overrides[$index]->getAmount(),
                    'amount' => (string) $overrides[$index]->getAmount(),
                ],
                $nightDates,
                array_keys($nightDates),
            )
            : array_map(
                fn (NightPrice $night, int $index): array => [
                    'date' => $night->date->toDateString(),
                    'rate_plan_id' => $ratePlan->id,
                    'base_amount' => (string) $night->base->getAmount(),
                    'extra_amount' => (string) $night->extra->getAmount(),
                    'supplement_amount' => (string) $night->supplement->getAmount(),
                    'discount_amount' => (string) $night->discountAmount->getAmount(),
                    'override_amount' => $overrides === null ? null : (string) $overrides[$index]->getAmount(),
                    'amount' => (string) ($overrides === null ? $night->net() : $overrides[$index])->getAmount(),
                ],
                $quote->nights,
                array_keys($quote->nights),
            ));

        $this->savePriceParts($ratePlan, $nights, $quote, $data, $overrides);

        $unit->childAges()->createMany(array_map(fn (int $age): array => ['age' => $age], $data->childAges));

        foreach ($data->addOns as $addOn) {
            $addOnResult = ($this->addUnitAddOn)($actor, $unit, $addOn);

            if ($addOnResult->isRefused()) {
                throw new ReservationRefused(ReservationResult::refused((string) $addOnResult->refusal, $lineIndex));
            }
        }

        foreach ($this->inTravelOrder($data->legs) as $leg) {
            if ($actor === null) {
                throw new ReservationRefused($refuse(ReservationResult::REFUSAL_INVALID_STAY));
            }

            $legResult = ($this->setLeg)($actor, $unit, $leg);

            if ($legResult->isRefused()) {
                throw new ReservationRefused(ReservationResult::refused((string) $legResult->refusal, $lineIndex, null, $legResult->detail, $leg->part === 1
                    ? $leg->mode->value.'.'.$leg->direction->value
                    : $leg->mode->value.'.'.$leg->direction->value.'_parts.'.($leg->part - 2)));
            }
        }

        ($this->logDeclinedAutoAddOns)($actor, $reservation, $unit, $data->declinedAutoAddOns);

        $this->log($actor, $reservation, $unit, $restrictionOverride, $overrideTotal, $data->overrideReason);

        ($this->syncReservationStatus)($reservation);

        $routing = ($this->syncRoutingRules)($reservation);

        return ReservationResult::created($reservation, $routing->unitsWithPostedRoomLines, $routing->unitAdvances, $unit);
    }

    /**
     * Keep a package's price parts on the booked nights: the ones each night was quoted with, or a package leg's share of
     * the parts of the whole package. See docs/09-packages/06-price-parts.md#bookings.
     *
     * @param  Collection<int, UnitNight>  $nights
     * @param  list<Money>|null  $overrides
     */
    private function savePriceParts(RatePlan $ratePlan, Collection $nights, RateQuote $quote, NewUnitData $data, ?array $overrides): void
    {
        $split = array_map(fn (NightPrice $night): array => $night->parts, $quote->nights);

        if ($data->packageParts !== null && $overrides !== null && $overrides !== []) {
            $currency = $overrides[0]->getCurrency();
            $amounts = $data->packageParts['parts'];
            $parts = $ratePlan->parts()->whereIn('id', array_keys($amounts))->get()
                ->map(fn (RatePlanPart $part): StayPricePart => new StayPricePart($part, Money::of($amounts[$part->id], $currency)))->all();
            $split = $this->packagePriceParts->ofPackage($overrides, array_values($parts), Money::of($data->packageParts['of'], $currency), $ratePlan->inclusions, $data->adults + count($data->childAges));
        }

        foreach ($nights->values() as $index => $night) {
            if (($split[$index] ?? []) !== []) {
                ($this->saveNightPriceParts)($night, $split[$index]);
            }
        }
    }

    private function isRoomOnlyDiscountOf(Reservation $reservation, int $discountId): bool
    {
        return Discount::query()
            ->where('property_id', $reservation->property_id)
            ->active()
            ->where('scope', DiscountScope::RoomOnly)
            ->whereKey($discountId)
            ->exists();
    }

    /**
     * Whether the actor may book past restrictions in the reservation's property. A booking with no actor never may.
     * The permission team is switched to that property and put back afterwards.
     */
    private function canOverrideRestrictions(?User $actor, Reservation $reservation): bool
    {
        if ($actor === null) {
            return false;
        }

        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($reservation->property_id);

        try {
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            return $actor->can(PermissionEnum::RatesOverrideRestrictions->value);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /**
     * The stay dates, one for each night from arrival up to the day before departure.
     *
     * @return list<string>
     */
    private function stayDates(CarbonInterface $arrival, CarbonInterface $departure): array
    {
        $dates = [];

        for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    /**
     * Spread a stay total evenly over the nights, rounded down to the cent. The last night takes the remainder.
     *
     * @return list<Money>
     */
    private function spread(Money $total, int $nights): array
    {
        $even = $total->dividedBy($nights, RoundingMode::Down);
        $amounts = array_fill(0, $nights - 1, $even);
        $amounts[] = $total->minus($even->multipliedBy($nights - 1));

        return $amounts;
    }

    /**
     * @param  array{reason: string, violations: list<string>}|null  $restrictionOverride
     */
    private function log(?User $actor, Reservation $reservation, ReservationUnit $unit, ?array $restrictionOverride, ?Money $overrideTotal, ?string $overrideReason): void
    {
        $properties = [
            'property_id' => $reservation->property_id,
            'reservation_unit_id' => $unit->id,
            'room_type_id' => $unit->room_type_id,
            'rate_plan_id' => $unit->rate_plan_id,
            'arrival_date' => $unit->arrival_date->toDateString(),
            'departure_date' => $unit->departure_date->toDateString(),
        ];

        if ($restrictionOverride !== null) {
            $properties['restriction_override_reason'] = $restrictionOverride['reason'];
            $properties['restriction_violations'] = $restrictionOverride['violations'];
        }

        if ($overrideTotal !== null) {
            $properties['override_total'] = (string) $overrideTotal->getAmount();
            $properties['override_reason'] = trim((string) $overrideReason) === '' ? null : trim((string) $overrideReason);
        }

        activity()
            ->performedOn($reservation)
            ->causedBy($actor)
            ->event('reservation.unit_added')
            ->withProperties($properties)
            ->log('Unit added to reservation');
    }

    /**
     * The rooms of the reservation once this one is added: its live units of a Room room type, plus one.
     */
    private function roomsAfterAdding(Reservation $reservation): int
    {
        return $reservation->units()
            ->whereIn('status', array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->whereHas('roomType', fn ($roomTypes) => $roomTypes->where('sell_unit', SellUnit::Room))
            ->count() + 1;
    }

    /**
     * The legs in the order a guest travels (`SetTransportLegs::travelOrder()`), the order Set transport uses too, and
     * the parts of a transfer from the first.
     *
     * @param  list<TransportLegData>  $legs
     * @return list<TransportLegData>
     */
    private function inTravelOrder(array $legs): array
    {
        $order = array_map(fn (array $leg): string => $leg[0]->value.'.'.$leg[1]->value, SetTransportLegs::travelOrder());

        usort($legs, fn (TransportLegData $a, TransportLegData $b): int => [array_search($a->mode->value.'.'.$a->direction->value, $order, true), $a->part] <=> [array_search($b->mode->value.'.'.$b->direction->value, $order, true), $b->part]);

        return $legs;
    }
}
