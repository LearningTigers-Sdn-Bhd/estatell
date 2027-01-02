<?php

namespace App\Actions\FrontDesk;

use App\Actions\Boats\SyncBoatTripsToStay;
use App\Actions\ExtraBeds\ShiftExtraBedsWithStay;
use App\Actions\Facilities\MoveFacilityBookingsWithStay;
use App\Actions\Packages\SaveNightPriceParts;
use App\Actions\Reservations\SyncReservationStatus;
use App\Actions\Transfers\SyncTransfersToStay;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Enums\WebhookEvent;
use App\Events\ReservationChanged;
use App\Events\StayDatesChanged;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\ExtraBeds\ExtraBedParty;
use App\Services\FrontDesk\ArrivedEarlier;
use App\Services\FrontDesk\CarriedRooms;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Packages\PackageStayDates;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use App\Services\Reservations\StayChoiceCheck;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChangeUnitDates
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private RestrictionCheck $restrictionCheck,
        private AvailabilityService $availability,
        private CarriedRooms $carriedRooms,
        private RateQuoteService $rateQuoteService,
        private ProcessEarlyDeparture $processEarlyDeparture,
        private AddNightlyAddOnRows $addNightlyAddOnRows,
        private SyncReservationStatus $syncReservationStatus,
        private SyncBoatTripsToStay $syncBoatTripsToStay,
        private SyncTransfersToStay $syncTransfersToStay,
        private ArrivedEarlier $arrivedEarlier,
        private PackageStayDates $packageStayDates,
        private MoveFacilityBookingsWithStay $moveFacilityBookings,
        private ShiftAddOnsWithStay $shiftAddOnsWithStay,
        private ShiftExtraBedsWithStay $shiftExtraBedsWithStay,
        private ExtraBedParty $extraBedParty,
        private StayChoiceCheck $stayChoiceCheck,
        private SaveNightPriceParts $saveNightPriceParts,
    ) {}

    /**
     * Change the dates of one unit. A Confirmed unit can change arrival and departure. A CheckedIn unit can change
     * only its departure, and not to a date before the business date. A Confirmed unit that arrives on the business
     * date may move its arrival one or two days back when it departs on the business date or later (`ArrivedEarlier`):
     * those nights copy the price and room or bed of the booked first night and skip the restriction check, as a past
     * stay does. Only the staff Change dates form passes `$allowArrivedEarlier`, so a channel modification, a stay move
     * or a replay never moves an arrival into the past. The unit row and its room type row are locked
     * first. Every check runs before the first write, so a refusal writes and logs nothing.
     *
     * Nights that stay keep their stored prices, rate plan and room or bed: a rate change never touches an existing
     * booking. Nights that go are deleted. Nights that are added are priced by `RateQuoteService` for the added
     * stretch only (so a long-stay discount does not reach the old nights), and they try to keep the room or bed of
     * the neighbouring night when it is free (`unassignedNights` counts those that could not). When no old night stays,
     * the neighbour is the nearest night of the old stay, so a stay moved to other dates keeps its room. Each nightly add-on
     * gets rows for the new nights (`AddNightlyAddOnRows`). When the arrival moves, the reservation's facility bookings and the
     * unit's dated add-ons move with it, and those after a shorter stay are cancelled or removed
     * (`MoveFacilityBookingsWithStay`, `ShiftAddOnsWithStay`). A guest who came earlier keeps them on their dates.
     * Its extra beds follow the new dates while they are free (`ShiftExtraBedsWithStay`).
     * `$choices` are what staff picked in the form in place of that (`StayChoices`). They are checked
     * (`StayChoiceCheck`) with the reservation's bookings and facilities locked, before the first write, and a refusal
     * (`stay_choice_refused`) comes with `choiceRefusal`, which names the booking or add-on. `ChangeGroupDates` checks
     * them for all its units first.
     *
     * A shorter departure runs `ProcessEarlyDeparture`: the removal of the unused nights, and the early departure policy
     * fee (`$doNotCharge`, `$reason` and `$expectedFee` work as in `CancelUnit`) only for a CheckedIn unit. A Confirmed
     * unit that has not arrived changes dates with no fee and no policy checks. A change that also moves the arrival is
     * a new booking of the unit, not an early departure, so it has no fee either. New nights must pass `RestrictionCheck`: a restriction needs `$restrictionOverrideReason`,
     * which the route passes only to a user with `rates.override-restrictions`. A unit on a Package plan
     * is priced by `PackageStayDates`: the package price moves with the stay, and nights beyond the package are priced on
     * the package's Extra nights plan (their restriction check is on that plan). A day use unit is refused (`day_use_unit`), which has no nights to change. Permissions are checked by the route. See docs/18-front-desk/01-check-in-and-check-out.md.
     */
    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        bool $doNotCharge = false,
        ?string $reason = null,
        ?string $expectedFee = null,
        ?string $restrictionOverrideReason = null,
        bool $allowArrivedEarlier = false,
        ?StayChoices $choices = null,
    ): StayDatesResult {
        try {
            return $this->change($actor, $unit, $arrival, $departure, $doNotCharge, $reason, $expectedFee, $restrictionOverrideReason, $allowArrivedEarlier, $choices);
        } catch (StayDatesRefused $refused) {
            return $refused->result;
        }
    }

    private function change(
        ?User $actor,
        ReservationUnit $unit,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        bool $doNotCharge,
        ?string $reason,
        ?string $expectedFee,
        ?string $restrictionOverrideReason,
        bool $allowArrivedEarlier,
        ?StayChoices $choices,
    ): StayDatesResult {
        return DB::transaction(function () use ($actor, $unit, $arrival, $departure, $doNotCharge, $reason, $expectedFee, $restrictionOverrideReason, $allowArrivedEarlier, $choices): StayDatesResult {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
            }

            if ($locked->stay_type === StayType::DayUse) {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_DAY_USE_UNIT);
            }

            $businessDate = $this->currentBusinessDate->date($locked->property);

            if ($businessDate === null) {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $newArrival = CarbonImmutable::instance($arrival)->startOfDay();
            $newDeparture = CarbonImmutable::instance($departure)->startOfDay();
            $oldArrival = $locked->arrival_date->toImmutable();
            $oldDeparture = $locked->departure_date->toImmutable();

            if ($newDeparture->lte($newArrival)) {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_INVALID_STAY);
            }

            if ($newArrival->equalTo($oldArrival) && $newDeparture->equalTo($oldDeparture)) {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_DATES_UNCHANGED);
            }

            if ($locked->status === UnitStatus::CheckedIn) {
                if (! $newArrival->equalTo($oldArrival)) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_ARRIVAL_LOCKED);
                }

                if ($newDeparture->lt($businessDate)) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_DEPARTURE_IN_PAST);
                }
            } elseif (! $newArrival->equalTo($oldArrival) && $newArrival->lt($businessDate)) {
                if (! $allowArrivedEarlier || ! $this->arrivedEarlier->applies($locked, $newArrival, $businessDate)) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_ARRIVAL_IN_PAST);
                }

                if ($this->arrivedEarlier->endedBeforeToday($newDeparture, $businessDate)) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_ENDED_BEFORE_TODAY);
                }
            }

            // A guest who came earlier: the nights before the booked arrival copy the booked first night (price and room), so they are not quoted.
            $template = $allowArrivedEarlier && $this->arrivedEarlier->applies($locked, $newArrival, $businessDate)
                ? $locked->nights()->orderBy('date')->first()
                : null;

            $ratePlan = $locked->ratePlan()->firstOrFail();

            $package = null;

            if ($ratePlan->fixed_nights !== null) {
                if ($template !== null) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_ARRIVAL_IN_PAST);
                }

                $package = $this->packageStayDates->plan($locked, $newArrival, $newDeparture);

                if ($package->isRefused()) {
                    return StayDatesResult::refused((string) $package->refusal);
                }
            }

            $roomType = RoomType::query()->lockForUpdate()->findOrFail($locked->room_type_id);
            $addedNights = $this->addedNights($newArrival, $newDeparture, $oldArrival, $oldDeparture);
            $quotedNights = match (true) {
                $package !== null => [],
                $template === null => $addedNights,
                default => array_values(array_filter($addedNights, fn (CarbonImmutable $night): bool => $night->gte($oldArrival))),
            };
            $restricted = $package === null
                ? $quotedNights !== [] && $this->restrictionCheck->violations($ratePlan->id, $roomType->id, $template === null ? $newArrival : $oldArrival, $newDeparture) !== []
                : $package->extraDates !== [] && $this->restrictionCheck->violations($package->extraPlan->id, $roomType->id, $package->extraDates[0], $package->extraDates[array_key_last($package->extraDates)]->addDay()) !== [];

            if ($restricted && trim((string) $restrictionOverrideReason) === '') {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_RESTRICTED);
            }

            if ($addedNights !== []) {
                $soldOut = array_find(
                    $this->availability->nights($roomType, $newArrival, $newDeparture),
                    fn (NightAvailability $night): bool => $night->available < 1 && $this->isAdded($night->date, $addedNights),
                );

                if ($soldOut !== null) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_NOT_AVAILABLE);
                }
            }

            $prices = [];

            if ($package !== null) {
                $extra = $this->packageStayDates->extraNights($locked, $roomType, $package);

                if ($extra['refusal'] !== null) {
                    return StayDatesResult::refused($extra['refusal']);
                }

                $prices = [...$package->packageNights, ...$extra['nights']];
            }

            $party = $this->extraBedParty->priced($locked);

            foreach ($this->runs($quotedNights) as $run) {
                $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
                    $ratePlan,
                    $roomType,
                    $run[0],
                    $run[array_key_last($run)]->addDay(),
                    $party['adults'],
                    $party['childAges'],
                    1,
                    reservationId: $locked->reservation_id,
                ));

                if ($quote->isRefused()) {
                    return StayDatesResult::refused((string) $quote->refusal);
                }

                foreach ($quote->nights as $price) {
                    $prices[$price->date->toDateString()] = [
                        'base_amount' => (string) $price->base->getAmount(),
                        'extra_amount' => (string) $price->extra->getAmount(),
                        'supplement_amount' => (string) $price->supplement->getAmount(),
                        'discount_amount' => (string) $price->discountAmount->getAmount(),
                        'amount' => (string) $price->net()->getAmount(),
                    ];
                }
            }

            $currency = $locked->property->settings?->currency->getCurrencyCode() ?? 'MYR';
            $previousTotal = $this->total($locked, $currency);
            $previousNights = $locked->nights()->with($package === null ? [] : ['priceParts'])->orderBy('date')->get();
            $fee = '0.00';
            $feeCharged = false;
            // A guest who came earlier keeps what they booked: only a stay moved to other dates takes it along.
            $followArrival = $template === null;

            if ($choices !== null && ! $choices->isChecked()) {
                $this->moveFacilityBookings->lock($locked->reservation_id);
                $refusal = $this->stayChoiceCheck->refusal($locked->reservation_id, [[$locked, $newArrival, $newDeparture]], $businessDate, $followArrival, $choices);

                if ($refusal !== null) {
                    return StayDatesResult::refusedChoice($refusal);
                }
            }

            // The add-ons move before the rows outside the new dates are removed. An in-house unit's early departure can
            // still be refused: the refusal is thrown, so the moves roll back.
            $addOns = ($this->shiftAddOnsWithStay)($locked, $newArrival, $newDeparture, $businessDate, $followArrival, $choices);

            if ($newDeparture->lt($oldDeparture)) {
                $early = ($this->processEarlyDeparture)($actor, $locked, $newDeparture, $doNotCharge, $reason, $expectedFee, $locked->status === UnitStatus::CheckedIn, $newArrival);

                if ($early->isRefused()) {
                    throw new StayDatesRefused($early);
                }

                $fee = $early->fee;
                $feeCharged = $early->feeCharged;
            }

            $locked->nights()->whereDate('date', '<', $newArrival->toDateString())->delete();
            $locked->addOns()->whereNull('folio_line_id')->whereNotNull('service_date')->whereDate('service_date', '<', $newArrival->toDateString())->delete();
            $previousArrival = $locked->arrival_date->toDateString();
            $previousDeparture = $locked->departure_date->toDateString();
            $locked->forceFill(['arrival_date' => $newArrival, 'departure_date' => $newDeparture])->save();
            ($this->syncBoatTripsToStay)($locked, $oldArrival->toDateString(), $oldDeparture->toDateString());
            ($this->syncTransfersToStay)($locked);
            event(ReservationChanged::forUnit($locked, $previousArrival, $previousDeparture));
            $stayEffects = new StayChangeEffects(
                ($this->moveFacilityBookings)($actor, $locked, $oldArrival->toDateString(), $oldDeparture->toDateString(), $businessDate, $followArrival, $choices),
                $addOns,
                ($this->shiftExtraBedsWithStay)($locked, $oldArrival, $oldDeparture, $businessDate->toImmutable(), $followArrival),
            );

            $unassigned = $this->addNights($locked, $roomType, $addedNights, $prices, $previousNights, $template);

            // A package's kept nights take their new price too: the package moves with the stay.
            foreach ($package === null ? [] : $prices as $date => $columns) {
                $locked->nights()->whereDate('date', $date)->update($columns);
            }

            if ($package !== null && $package->packageNights !== []) {
                $this->saveNightPriceParts->carry($locked, $previousNights->where('rate_plan_id', $locked->rate_plan_id)->values(), array_keys($package->packageNights));
            }

            ($this->addNightlyAddOnRows)($locked, $addedNights, $businessDate->toImmutable());

            $newTotal = $this->total($locked, $currency);

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_dates_changed')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'arrival_date' => $newArrival->toDateString(),
                    'departure_date' => $newDeparture->toDateString(),
                    'previous_arrival_date' => $oldArrival->toDateString(),
                    'previous_departure_date' => $oldDeparture->toDateString(),
                    'previous_total' => (string) $previousTotal->getAmount(),
                    'total' => (string) $newTotal->getAmount(),
                    'fee' => $fee,
                    'did_not_charge' => $doNotCharge,
                    'reason' => filled($reason) ? trim((string) $reason) : null,
                    'restriction_override_reason' => ($quotedNights !== [] || ($package->extraDates ?? []) !== []) && filled($restrictionOverrideReason) ? trim((string) $restrictionOverrideReason) : null,
                    'extra_night_rate_plan_id' => $package?->extraPlan?->id,
                    'unassigned_nights' => $unassigned,
                    'add_ons_moved' => $addOns->moved,
                    'add_ons_kept' => $addOns->kept,
                    'add_ons_removed' => $addOns->removed,
                    'business_date' => $businessDate->toDateString(),
                ])
                ->log('Unit dates changed');

            ($this->syncReservationStatus)($locked->reservation);

            StayDatesChanged::dispatch($locked->property_id, $locked->id);

            app(TriggerWebhook::class)(WebhookEvent::BookingUpdated, $locked->property_id, Reservation::class, $locked->reservation_id);

            return StayDatesResult::done($locked, $fee, $feeCharged, $previousTotal, $newTotal, $unassigned, $stayEffects);
        });
    }

    /**
     * The dates in the new stay that the unit does not hold now.
     *
     * @return list<CarbonImmutable>
     */
    private function addedNights(CarbonImmutable $newArrival, CarbonImmutable $newDeparture, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): array
    {
        $added = [];

        for ($night = $newArrival; $night->lt($newDeparture); $night = $night->addDay()) {
            if ($night->lt($oldArrival) || $night->gte($oldDeparture)) {
                $added[] = $night;
            }
        }

        return $added;
    }

    /**
     * @param  list<CarbonImmutable>  $added
     */
    private function isAdded(CarbonInterface $date, array $added): bool
    {
        return array_any($added, fn (CarbonImmutable $night): bool => $night->toDateString() === $date->toDateString());
    }

    /**
     * Group dates into runs of consecutive nights.
     *
     * @param  list<CarbonImmutable>  $dates
     * @return list<non-empty-list<CarbonImmutable>>
     */
    private function runs(array $dates): array
    {
        $runs = [];

        foreach ($dates as $date) {
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last][array_key_last($runs[$last])]->addDay()->equalTo($date)) {
                $runs[$last][] = $date;

                continue;
            }

            $runs[] = [$date];
        }

        return $runs;
    }

    /**
     * Create the added nights, and give each the room or bed `CarriedRooms` finds when it is free. A guest who came
     * earlier (`$template`, the booked first night) gets the nights before the booked arrival with the template's price.
     *
     * @param  list<CarbonImmutable>  $added
     * @param  array<string, array<string, mixed>>  $prices  The night columns by date: the price, and for a package night its rate plan.
     * @param  Collection<int, UnitNight>  $previous  The nights before the change, in date order.
     * @return int the number of added nights left without a room or bed that the neighbour had
     */
    private function addNights(ReservationUnit $unit, RoomType $roomType, array $added, array $prices, Collection $previous, ?UnitNight $template = null): int
    {
        $unassigned = 0;

        foreach ($this->carriedRooms->forRuns($unit, $roomType, $previous, $this->runs($added), $unit->arrival_date->toImmutable(), $unit->departure_date->toImmutable()) as ['dates' => $run, 'carried' => $carried, 'free' => $free]) {
            foreach ($run as $date) {
                $amounts = $prices[$date->toDateString()]
                    ?? $template?->only(['base_amount', 'extra_amount', 'supplement_amount', 'discount_amount', 'amount'])
                    ?? [];

                $unit->nights()->create([
                    'date' => $date->toDateString(),
                    'rate_plan_id' => $unit->rate_plan_id,
                    'room_id' => $free && $roomType->sell_unit === SellUnit::Room ? $carried : null,
                    'bed_id' => $free && $roomType->sell_unit === SellUnit::Bed ? $carried : null,
                    ...$amounts,
                ]);
            }

            if ($carried !== null && ! $free) {
                $unassigned += count($run);
            }
        }

        return $unassigned;
    }

    private function total(ReservationUnit $unit, string $currency): Money
    {
        return $unit->nights()->get()->reduce(fn (Money $sum, UnitNight $night): Money => $sum->plus($night->amount), Money::zero($currency));
    }
}
