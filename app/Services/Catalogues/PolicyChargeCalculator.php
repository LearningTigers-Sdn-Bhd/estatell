<?php

namespace App\Services\Catalogues;

use App\Enums\PolicyChargeMode;
use App\Enums\PolicyRateBasis;
use App\Enums\PolicyScope;
use App\Enums\StayType;
use App\Enums\SystemTransactionCode;
use App\Models\ReservationUnit;
use App\Models\RoomRevenuePolicy;
use App\Models\UnitNight;
use App\Services\ExtraBeds\ExtraBedParty;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Works out what a no-show, cancellation, early departure or late check-out policy charges for a unit, before tax.
 * A paid cancellation charges the step that matches the days from the business date to arrival (`CancellationSteps`).
 * It reads only. The front desk Actions post the amount through `PostFolioCharge`. The policy applies as it is now, unless
 * an online booking saved its own terms (`CancellationPolicy`). A day use unit has no nights: its block counts as one night priced at
 * `unit_day_uses.amount`, so First night, Whole stay and One charge all give the block price and Unused nights gives
 * nothing. Current rate prices the block again with `RateQuoteService::quoteDayUse()` and keeps the booked amount when
 * that is refused. A Nightly no-show charges each missed night not charged yet, up to the business date (`NoShowNights`).
 */
class PolicyChargeCalculator
{
    public function __construct(
        private ExtraBedParty $extraBedParty,
        private RateQuoteService $rateQuoteService,
        private CurrentBusinessDate $currentBusinessDate,
        private CancellationSteps $cancellationSteps,
        private NoShowNights $noShowNights,
    ) {}

    /**
     * @param  CarbonInterface|null  $newDeparture  The new departure date, needed for an Unused nights policy. The unit still holds its booked nights.
     */
    public function calculate(RoomRevenuePolicy $policy, ReservationUnit $unit, ?CarbonInterface $newDeparture = null): PolicyCharge
    {
        $currency = $unit->property()->firstOrFail()->settings->currency->getCurrencyCode();
        $zero = Money::zero($currency);

        if ($policy->code === SystemTransactionCode::EarlyDepartureRevenue && $newDeparture !== null && $unit->ratePlan()->value('fixed_nights') !== null) {
            return new PolicyCharge($this->unusedPackageNights($unit, $newDeparture, $zero));
        }

        if ($this->cancellationSteps->usesSteps($policy)) {
            $step = $this->cancellationSteps->stepFor($this->cancellationSteps->of($policy), $this->daysBeforeArrival($unit));

            if ($step === null) {
                return new PolicyCharge($zero);
            }

            if ($this->cancellationSteps->isFree($step)) {
                return new PolicyCharge($zero, withinFreeWindow: true);
            }

            $policy = $this->cancellationSteps->chargedAt($policy, $step);
        }

        if ($policy->charge_mode === PolicyChargeMode::Free) {
            return new PolicyCharge($zero);
        }

        if ($unit->stay_type === StayType::DayUse) {
            return $this->dayUseCharge($policy, $unit, $zero);
        }

        if ($policy->applies_to === PolicyScope::Nightly) {
            return new PolicyCharge($this->missedNightsTotal($policy, $unit, $zero));
        }

        $nights = $this->chargedNights($policy, $unit, $newDeparture);

        if ($nights->isEmpty() && $policy->applies_to === PolicyScope::UnusedNights) {
            return new PolicyCharge($zero);
        }

        return new PolicyCharge($this->amount($policy, $this->baseAmount($policy, $unit, $nights, $zero)));
    }

    /**
     * A package is not refunded when the guest leaves early (Tanini's terms): the early departure fee is the price of
     * the package nights not used, whatever the policy says. Nights beyond the package (on the Extra nights plan) go
     * with no fee.
     */
    private function unusedPackageNights(ReservationUnit $unit, CarbonInterface $newDeparture, Money $zero): Money
    {
        return $unit->nights()
            ->where('rate_plan_id', $unit->rate_plan_id)
            ->whereDate('date', '>=', $newDeparture->toDateString())
            ->get()
            ->reduce(fn (Money $sum, UnitNight $night): Money => $sum->plus($night->amount), $zero);
    }

    private function dayUseCharge(RoomRevenuePolicy $policy, ReservationUnit $unit, Money $zero): PolicyCharge
    {
        $dayUse = $unit->dayUse()->first();

        if ($dayUse === null || $policy->applies_to === PolicyScope::UnusedNights) {
            return new PolicyCharge($zero);
        }

        $base = Money::of($dayUse->amount, $zero->getCurrency());

        if ($policy->percent_basis === PolicyRateBasis::CurrentRate) {
            $quote = $this->rateQuoteService->quoteDayUse($unit->roomType()->firstOrFail(), $unit->ratePlan()->firstOrFail(), $dayUse->date, $dayUse->hours);
            $base = $quote->isRefused() ? $base : $quote->amount;
        }

        return new PolicyCharge($this->amount($policy, $base));
    }

    /**
     * What a Nightly no-show charges for one missed night: the percent of that night, or the fixed amount once per night.
     */
    public function nightCharge(RoomRevenuePolicy $policy, ReservationUnit $unit, UnitNight $night): Money
    {
        $zero = Money::zero($unit->property->settings->currency->getCurrencyCode());

        return $this->amount($policy, $this->baseAmount($policy, $unit, new EloquentCollection([$night]), $zero));
    }

    /**
     * The nights missed up to the business date (the arrival date when there is none) that are not charged yet, each
     * charged on its own, so the total is what `ChargeNoShowNights` posts.
     */
    private function missedNightsTotal(RoomRevenuePolicy $policy, ReservationUnit $unit, Money $zero): Money
    {
        $upTo = $this->currentBusinessDate->date($unit->property()->firstOrFail()) ?? $unit->arrival_date;

        return $this->noShowNights->missed($unit, $upTo)
            ->reduce(fn (Money $sum, UnitNight $night): Money => $sum->plus($this->nightCharge($policy, $unit, $night)), $zero);
    }

    /**
     * What the policy charges when the nights it covers add up to `$base`. A fixed amount ignores `$base`.
     */
    public function amount(RoomRevenuePolicy $policy, Money $base): Money
    {
        return match ($policy->charge_mode) {
            PolicyChargeMode::Free => Money::zero($base->getCurrency()),
            PolicyChargeMode::FixedAmount => Money::of($policy->amount, $base->getCurrency()),
            PolicyChargeMode::Percentage => $base->multipliedBy($policy->percent, RoundingMode::HalfUp)->dividedBy(100, RoundingMode::HalfUp),
        };
    }

    /**
     * Days from the business date to the arrival date. With no business date the cancellation counts as on the arrival
     * day, so the last step applies.
     */
    private function daysBeforeArrival(ReservationUnit $unit): int
    {
        $businessDate = $this->currentBusinessDate->date($unit->property()->firstOrFail());

        return $businessDate === null ? 0 : (int) $businessDate->diffInDays($unit->arrival_date->toImmutable()->startOfDay(), false);
    }

    /**
     * The nights the scope charges. A night already charged as a no-show is left out, so cancelling the rest of a held
     * stay does not charge it twice.
     *
     * @return EloquentCollection<int, UnitNight>
     */
    private function chargedNights(RoomRevenuePolicy $policy, ReservationUnit $unit, ?CarbonInterface $newDeparture): Collection
    {
        $nights = $unit->nights()->where('no_show', false)->orderBy('date')->get();

        return match ($policy->applies_to) {
            PolicyScope::FirstNight => $nights->take(1),
            PolicyScope::WholeStay => $nights,
            PolicyScope::OneCharge => $nights->slice(-1),
            PolicyScope::Nightly => throw new InvalidArgumentException('A Nightly policy is charged by missedNightsTotal().'),
            PolicyScope::UnusedNights => $this->unusedNights($nights, $newDeparture),
        };
    }

    /**
     * @param  EloquentCollection<int, UnitNight>  $nights
     * @return EloquentCollection<int, UnitNight>
     */
    private function unusedNights(Collection $nights, ?CarbonInterface $newDeparture): Collection
    {
        if ($newDeparture === null) {
            throw new InvalidArgumentException('An Unused nights policy needs the new departure date.');
        }

        $cutoff = $newDeparture->toDateString();

        return $nights->filter(fn (UnitNight $night): bool => $night->date->toDateString() >= $cutoff)->values();
    }

    /**
     * The rate the percent is taken of. A current rate that cannot be quoted falls back to the booked rate.
     *
     * @param  EloquentCollection<int, UnitNight>  $nights
     */
    private function baseAmount(RoomRevenuePolicy $policy, ReservationUnit $unit, Collection $nights, Money $zero): Money
    {
        $booked = $nights->reduce(fn (Money $sum, UnitNight $night): Money => $sum->plus($night->amount), $zero);

        if ($policy->percent_basis !== PolicyRateBasis::CurrentRate || $nights->isEmpty()) {
            return $booked;
        }

        $party = $this->extraBedParty->priced($unit);
        $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
            $unit->ratePlan()->firstOrFail(),
            $unit->roomType()->firstOrFail(),
            $nights->first()->date,
            $nights->last()->date->addDay(),
            $party['adults'],
            $party['childAges'],
            1,
            reservationId: $unit->reservation_id,
        ));

        return $quote->isRefused() ? $booked : $quote->total;
    }
}
