<?php

namespace App\Services\Reservations;

use App\Enums\BookingSourceType;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\FolioLine;
use App\Models\RatePlan;
use App\Models\ReservationUnit;
use App\Models\UnitNight;
use App\Services\ExtraBeds\ExtraBedParty;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Packages\PackagePartyPrice;
use App\Services\Property\PropertyToday;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Plans a change of a unit's guests (adults and child ages): the whole stay is quoted again for the new party, so the
 * long-stay discount still counts every night. A night not charged yet takes the new price, unless staff set its price
 * by hand. A charged night takes it only with `$repriceCharged`. A channel booking keeps its OTA price. The charged
 * per-guest add-ons to correct come from `PostedAddOnAdjustments`. A unit on a package plan is priced by
 * `PackagePartyPrice` instead: its nights not charged yet take the package's new price, set by hand as the package booking set it. A channel revision (`$channelRevision`) is never
 * refused for too many guests (an extra bed also allows one more, `ExtraBedParty`), because the OTA booking is already sold. It writes nothing. See docs/12-reservations/14-change-guests.md.
 */
class UnitPartyChangePreview
{
    public const REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const REFUSAL_DAY_USE = 'party_day_use';

    public const REFUSAL_BED_UNIT = 'party_bed_unit';

    public const REFUSAL_TOO_MANY_GUESTS = 'party_too_many_guests';

    public const REFUSAL_NOTHING_CHANGED = 'party_nothing_changed';

    public function __construct(
        private RateQuoteService $rateQuoteService,
        private PostedAddOnAdjustments $postedAddOnAdjustments,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private PackagePartyPrice $packagePartyPrice,
        private ExtraBedParty $extraBedParty,
    ) {}

    /**
     * @param  list<int>  $childAges
     */
    public function plan(ReservationUnit $unit, int $adults, array $childAges, bool $repriceCharged, bool $channelRevision = false): UnitPartyPlan
    {
        $unit->loadMissing(['roomType', 'ratePlan', 'reservation.bookingSource', 'childAges']);
        sort($childAges);

        if (! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
            return UnitPartyPlan::refused(self::REFUSAL_UNIT_NOT_OPEN);
        }

        if ($unit->stay_type === StayType::DayUse) {
            return UnitPartyPlan::refused(self::REFUSAL_DAY_USE);
        }

        if ($unit->roomType->sell_unit === SellUnit::Bed) {
            return UnitPartyPlan::refused(self::REFUSAL_BED_UNIT);
        }

        if ($adults < 1 || (! $channelRevision && ! $this->extraBedParty->fits($unit, $adults, count($childAges)))) {
            return UnitPartyPlan::refused(self::REFUSAL_TOO_MANY_GUESTS);
        }

        $currentAges = $unit->childAges->pluck('age')->map(fn (mixed $age): int => (int) $age)->sort()->values()->all();

        if ($adults === $unit->adults && $childAges === $currentAges) {
            return UnitPartyPlan::refused(self::REFUSAL_NOTHING_CHANGED);
        }

        $nights = $unit->nights()->orderBy('date')->get();
        $charged = FolioLine::query()
            ->whereIn('idempotency_key', $nights->map(fn (UnitNight $night): string => 'night:'.$night->id)->all())
            ->pluck('idempotency_key')
            ->flip();
        // An extra bed's own price covers a guest past the room's limit, so the room rate leaves that guest out.
        $priced = $this->extraBedParty->priced($unit, $adults, $childAges);
        $fromChannel = $unit->reservation->bookingSource?->type === BookingSourceType::Ota;
        $prices = [];
        $package = $fromChannel ? null : $this->packagePartyPrice->plan($unit, $nights, $charged, $adults, $childAges);

        if ($package !== null && $package['refusal'] !== null) {
            return UnitPartyPlan::refused($package['refusal'], $package['detail'] ?? null);
        }

        foreach ($package['amounts'] ?? [] as $nightId => $amount) {
            $night = $nights->firstWhere('id', $nightId);
            $price = Money::of($amount, $unit->property->settings->currency->getCurrencyCode());
            $prices[$night->date->toDateString()] = NightPrice::of($night->date, $price, $price->multipliedBy(0), $price->multipliedBy(0))->withParts($package['parts'][$nightId] ?? []);
        }

        // A package's nights beyond the package (Extend) are on another plan: they are quoted on it, run by run.
        foreach ($package === null ? [] : $this->extraRuns($unit, $nights) as $run) {
            $quote = $this->rateQuoteService->quote(new RateQuoteRequest($run['plan'], $unit->roomType, $run['from'], $run['to'], $priced['adults'], $priced['childAges'], reservationId: $unit->reservation_id));

            if ($quote->isRefused()) {
                return UnitPartyPlan::refused((string) $quote->refusal, $quote->refusalDetail);
            }

            foreach ($quote->nights as $price) {
                $prices[$price->date->toDateString()] = $price;
            }
        }

        if ($package === null && ! $fromChannel && $nights->isNotEmpty()) {
            $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
                $unit->ratePlan,
                $unit->roomType,
                $unit->arrival_date,
                $unit->departure_date,
                $priced['adults'],
                $priced['childAges'],
                reservationId: $unit->reservation_id,
            ));

            if ($quote->isRefused()) {
                return UnitPartyPlan::refused((string) $quote->refusal, $quote->refusalDetail);
            }

            foreach ($quote->nights as $price) {
                $prices[$price->date->toDateString()] = $price;
            }
        }

        $rows = [];
        $before = BigDecimal::zero();
        $after = BigDecimal::zero();

        foreach ($nights as $night) {
            $price = $prices[$night->date->toDateString()] ?? null;
            $isCharged = $charged->has('night:'.$night->id);
            $isPackageNight = $package !== null && $night->rate_plan_id === $unit->rate_plan_id;
            $overridden = ! $isPackageNight && $night->override_amount !== null;
            $changes = $price !== null && ! $overridden && (! $isCharged || $repriceCharged || $isPackageNight)
                && ! BigDecimal::of((string) $price->net()->getAmount())->isEqualTo($night->amount);
            $rows[] = ['night' => $night, 'price' => $price, 'charged' => $isCharged, 'overridden' => $overridden, 'changes' => $changes];
            $before = $before->plus($night->amount);
            $after = $after->plus($changes ? (string) $price->net()->getAmount() : $night->amount);
        }

        $businessDate = $this->currentBusinessDate->date($unit->property) ?? $this->propertyToday->date($unit->property);
        $postedAddOns = $this->postedAddOnAdjustments->plan($unit, $adults, $childAges, $businessDate);

        return UnitPartyPlan::planned($unit, $adults, $childAges, $rows, $fromChannel, $repriceCharged, (string) $before->toScale(2), (string) $after->toScale(2), $postedAddOns);
    }

    /**
     * The runs of a package unit's nights on another plan (nights added beyond the package), with that plan.
     *
     * @param  Collection<int, UnitNight>  $nights
     * @return list<array{plan: RatePlan, from: CarbonImmutable, to: CarbonImmutable}>
     */
    private function extraRuns(ReservationUnit $unit, Collection $nights): array
    {
        $runs = [];

        foreach ($nights->where('rate_plan_id', '!==', $unit->rate_plan_id) as $night) {
            $last = array_key_last($runs);
            $date = $night->date->toImmutable();

            if ($last !== null && $runs[$last]['plan']->id === $night->rate_plan_id && $runs[$last]['to']->equalTo($date)) {
                $runs[$last]['to'] = $date->addDay();

                continue;
            }

            $runs[] = ['plan' => RatePlan::query()->findOrFail($night->rate_plan_id), 'from' => $date, 'to' => $date->addDay()];
        }

        return $runs;
    }
}
