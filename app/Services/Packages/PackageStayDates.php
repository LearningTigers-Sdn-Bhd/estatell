<?php

namespace App\Services\Packages;

use App\Enums\SellUnit;
use App\Enums\UnitStatus;
use App\Models\RatePlan;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Services\ExtraBeds\ExtraBedParty;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Prices new dates of a unit on a package plan, for `ChangeUnitDates` and its preview. The package price never changes
 * with the dates: the package is a fixed price (Tanini's terms: changes are subject to availability, and unused nights
 * are not refunded).
 *
 * - A Confirmed unit moves freely. The first nights of the new stay, as many as the package nights it holds, carry the
 *   package nights' prices in order. A shorter stay keeps the whole package price, spread over the nights left in the
 *   same proportions.
 * - A Checked-in unit keeps its nights. Leaving early is an early departure: the package nights not used are charged
 *   as the fee (`PolicyChargeCalculator`), unless staff do not charge it with a reason.
 * - Nights beyond the package are priced on the package's **Extra nights** plan (`extra_night_rate_plan_id`), or for a
 *   dorm bed its **Extra nights for dorm beds** plan (`extra_bed_night_rate_plan_id`), and carry that rate plan, so they
 *   post its inclusions. With no such plan they are refused (`package_extra_plan_missing`).
 *
 * See docs/09-packages/02-package-prices.md#changes-after-booking.
 */
class PackageStayDates
{
    public const string REFUSAL_EXTRA_PLAN_MISSING = 'package_extra_plan_missing';

    /** The night columns a package night carries to its new date. */
    private const array COLUMNS = ['base_amount', 'extra_amount', 'supplement_amount', 'discount_amount', 'amount', 'override_amount', 'rate_plan_id'];

    public function __construct(private ExtraBedParty $extraBedParty, private RateQuoteService $rateQuoteService) {}

    public function plan(ReservationUnit $unit, CarbonImmutable $arrival, CarbonImmutable $departure): PackageDatesPlan
    {
        $plan = $unit->ratePlan()->firstOrFail();
        $nights = $unit->nights()->orderBy('date')->get();
        $dates = [];

        for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
            $dates[] = $date;
        }

        if ($unit->status === UnitStatus::CheckedIn) {
            $held = $nights->map(fn (UnitNight $night): string => $night->date->toDateString())->all();
            $packageNights = [];
            $extraDates = array_values(array_filter($dates, fn (CarbonImmutable $date): bool => ! in_array($date->toDateString(), $held, true)));
        } else {
            $package = $nights->where('rate_plan_id', $unit->rate_plan_id)->values();
            $count = min($package->count(), count($dates));
            $amounts = $this->amounts(array_values($package->all()), $count, $unit->property()->firstOrFail()->settings->currency->getCurrencyCode());
            $packageNights = [];

            foreach (array_slice($dates, 0, $count) as $index => $date) {
                $packageNights[$date->toDateString()] = [
                    ...$package[$index]->only(self::COLUMNS),
                    ...($amounts === null ? [] : ['amount' => $amounts[$index], 'override_amount' => $amounts[$index]]),
                ];
            }

            $extraDates = array_slice($dates, $count);
        }

        if ($extraDates === []) {
            return PackageDatesPlan::planned($packageNights, [], null);
        }

        $extraPlanId = $unit->roomType()->first(['id', 'sell_unit'])?->sell_unit === SellUnit::Bed ? $plan->extra_bed_night_rate_plan_id : $plan->extra_night_rate_plan_id;
        $extraPlan = $extraPlanId === null ? null : RatePlan::query()->where('property_id', $unit->property_id)->whereNull('archived_at')->find($extraPlanId);

        return $extraPlan === null
            ? PackageDatesPlan::refused(self::REFUSAL_EXTRA_PLAN_MISSING)
            : PackageDatesPlan::planned($packageNights, $extraDates, $extraPlan);
    }

    /**
     * The extra nights' columns by date, quoted on the Extra nights plan run by run, or the refusal of the quote.
     *
     * @return array{nights: array<string, array<string, mixed>>, refusal: string|null, refusalDate: CarbonInterface|null}
     */
    public function extraNights(ReservationUnit $unit, RoomType $roomType, PackageDatesPlan $plan): array
    {
        $nights = [];

        foreach ($this->runs($plan->extraDates) as $run) {
            $party = $this->extraBedParty->priced($unit);
            $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
                $plan->extraPlan,
                $roomType,
                $run[0],
                $run[array_key_last($run)]->addDay(),
                $party['adults'],
                $party['childAges'],
                1,
                reservationId: $unit->reservation_id,
            ));

            if ($quote->isRefused()) {
                return ['nights' => [], 'refusal' => (string) $quote->refusal, 'refusalDate' => $quote->refusalDate];
            }

            foreach ($quote->nights as $price) {
                $nights[$price->date->toDateString()] = [
                    'rate_plan_id' => $plan->extraPlan->id,
                    'base_amount' => (string) $price->base->getAmount(),
                    'extra_amount' => (string) $price->extra->getAmount(),
                    'supplement_amount' => (string) $price->supplement->getAmount(),
                    'discount_amount' => (string) $price->discountAmount->getAmount(),
                    'amount' => (string) $price->net()->getAmount(),
                    'override_amount' => null,
                ];
            }
        }

        return ['nights' => $nights, 'refusal' => null, 'refusalDate' => null];
    }

    /**
     * The package total spread over the first `$count` nights in the proportions of their prices, or null when every
     * package night is kept.
     *
     * @param  list<UnitNight>  $package
     * @return list<string>|null
     */
    private function amounts(array $package, int $count, string $currency): ?array
    {
        if ($count === count($package) || $count === 0) {
            return null;
        }

        $total = array_reduce($package, fn (Money $sum, UnitNight $night): Money => $sum->plus($night->amount), Money::zero($currency));
        $ratios = array_map(fn (UnitNight $night): string => (string) max(1, Money::of($night->amount, $currency)->getMinorAmount()->toInt()), array_slice($package, 0, $count));

        return array_map(fn (Money $share): string => (string) $share->getAmount(), $total->allocate($ratios, AllocationMode::FloorToLargestRemainder));
    }

    /**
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
}
