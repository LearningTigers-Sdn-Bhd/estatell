<?php

namespace App\Services\Packages;

use App\Data\Packages\PackageLineInputData;
use App\Enums\PackageDropOutPricing;
use App\Enums\UnitStatus;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\RatePlanPart;
use App\Models\ReservationUnit;
use App\Models\UnitNight;
use App\Services\Rates\Pricing\NightPricePart;
use App\Services\Rates\Pricing\PackagePriceParts;
use App\Services\Rates\Pricing\StayPricePart;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The new price of a package unit's nights when its guests change. The package is priced again for the whole booking
 * (every unit on the package plan, so the pax tier counts every room) from the package's first day, with the old party
 * and with the new one. The difference goes on this unit's package nights that are not charged yet, in proportion to
 * their prices. A guest added always pays. A lower price (guests dropped out) applies only when the package's **When
 * guests drop out** is Price the guests left at their tier; by default the price is kept (no refund). A package whose
 * nights are all charged is refused (`package_nights_charged`), and so is a party the package has no price for. See
 * docs/09-packages/02-package-prices.md#party-changes.
 */
class PackagePartyPrice
{
    public const string REFUSAL_NIGHTS_CHARGED = 'package_nights_charged';

    public function __construct(private PackagePriceQuote $priceQuote, private PackagePriceParts $packagePriceParts, private BookedPriceSplit $bookedPriceSplit) {}

    /**
     * The new amount of each package night by night id (empty when the price stays), a refusal, or null when the unit
     * is not on a package plan.
     *
     * @param  Collection<int, UnitNight>  $nights  The unit's nights.
     * @param  Collection<string, mixed>  $charged  The keys `night:{id}` of the charged nights.
     * @param  list<int>  $childAges
     * @return array{amounts: array<int, string>, parts?: array<int, list<NightPricePart>>, refusal: string|null, detail?: string|null}|null `parts` by night id, only for a booking that has price parts.
     */
    public function plan(ReservationUnit $unit, Collection $nights, Collection $charged, int $adults, array $childAges): ?array
    {
        $plan = $unit->ratePlan;

        if ($plan->fixed_nights === null) {
            return null;
        }

        $package = $nights->where('rate_plan_id', $unit->rate_plan_id)->values();

        if ($package->isEmpty()) {
            return null;
        }

        $units = ReservationUnit::query()
            ->where('reservation_id', $unit->reservation_id)
            ->where('rate_plan_id', $unit->rate_plan_id)
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])
            ->with('childAges')
            ->orderBy('id')
            ->get();
        $start = $this->packageStart($unit);
        $before = $this->priceQuote->lines($plan, $start, $this->lines($units, null, $adults, $childAges));
        $after = $this->priceQuote->lines($plan, $start, $this->lines($units, $unit->id, $adults, $childAges));

        if ($before['refusal'] !== null || $after['refusal'] !== null) {
            return ['amounts' => [], 'refusal' => (string) ($after['refusal'] ?? $before['refusal']), 'detail' => $after['refusal'] !== null ? $after['detail'] : $before['detail']];
        }

        $difference = Money::sum(...$after['totals'])->minus(Money::sum(...$before['totals']));

        if ($difference->isZero() || ($difference->isNegative() && $plan->drop_out_pricing !== PackageDropOutPricing::Reprice)) {
            return ['amounts' => [], 'refusal' => null];
        }

        $open = $package->reject(fn (UnitNight $night): bool => $charged->has('night:'.$night->id))->values();

        if ($open->isEmpty()) {
            return ['amounts' => [], 'refusal' => self::REFUSAL_NIGHTS_CHARGED];
        }

        $currency = $difference->getCurrency();
        $total = $open->reduce(fn (Money $sum, UnitNight $night): Money => $sum->plus($night->amount), Money::zero($currency))->plus($difference);
        $total = $total->isNegative() ? Money::zero($currency) : $total;
        $ratios = $open->map(fn (UnitNight $night): string => (string) max(1, Money::of($night->amount, $currency)->getMinorAmount()->toInt()))->all();
        $shares = $total->allocate($ratios, AllocationMode::FloorToLargestRemainder);

        return [
            'amounts' => $open->values()->mapWithKeys(fn (UnitNight $night, int $index): array => [$night->id => (string) $shares[$index]->getAmount()])->all(),
            'parts' => $this->parts($unit, $nights, $open, $shares, $before['parts'], $after['parts'], $adults + count($childAges)),
            'refusal' => null,
        ];
    }

    /**
     * The parts the Pricing tab gives the unit now (null when it has none), or the refusal.
     *
     * @param  Collection<int, ReservationUnit>  $units  The reservation's units on the same plan, with `childAges`.
     * @return array{parts: array{of: string, parts: array<int, string>}|null, refusal: string|null, detail: string|null}
     */
    public function sheetParts(ReservationUnit $unit, Collection $units): array
    {
        $units = $units->values();
        $quote = $this->priceQuote->lines($unit->ratePlan, $this->packageStart($unit), $this->lines($units, null, 0, []));

        return ['parts' => $quote['parts'][$units->search(fn (ReservationUnit $each): bool => $each->id === $unit->id)] ?? null, 'refusal' => $quote['refusal'], 'detail' => $quote['detail']];
    }

    /**
     * The price parts of the open nights at their new prices: each part changes by what the new party changes it by, so
     * the split follows the new pax tier. A booking made without parts stays without.
     *
     * @param  Collection<int, UnitNight>  $nights
     * @param  Collection<int, UnitNight>  $open
     * @param  list<Money>  $prices
     * @param  list<array{of: string, parts: array<int, string>}|null>  $before
     * @param  list<array{of: string, parts: array<int, string>}|null>  $after
     * @return array<int, list<NightPricePart>>
     */
    private function parts(ReservationUnit $unit, Collection $nights, Collection $open, array $prices, array $before, array $after, int $guests): array
    {
        EloquentCollection::make($open->all())->load('priceParts');

        if ($prices === [] || $open->every(fn (UnitNight $night): bool => $night->priceParts->isEmpty())) {
            return [];
        }

        $currency = $prices[0]->getCurrency();
        $inclusions = $unit->ratePlan->loadMissing('inclusions')->inclusions;
        $firstNightId = $nights->sortBy('date')->first()?->id;
        $firstNights = array_values($open->map(fn (UnitNight $night): bool => $night->id === $firstNightId)->all());
        $left = $this->packagePriceParts->afterInclusions(array_values($open->map(fn (UnitNight $night): Money => Money::of($night->amount, $currency))->all()), $inclusions, $unit->adults + $unit->children, $firstNights);
        $sum = fn (array $lines, ?int $partId): Money => array_reduce($lines, fn (Money $total, ?array $line): Money => $total->plus($line['parts'][$partId] ?? 0), Money::zero($currency));
        $parts = [];

        foreach ($open->values() as $index => $night) {
            foreach ($this->bookedPriceSplit->of($left[$index], $night->priceParts)['parts'] as ['part' => $booked, 'amount' => $amount]) {
                $key = $booked->rate_plan_part_id ?? 'removed-'.$booked->position;
                $parts[$key] ??= ['booked' => $booked, 'amount' => $sum($after, $booked->rate_plan_part_id)->minus($sum($before, $booked->rate_plan_part_id))];
                $parts[$key]['amount'] = $parts[$key]['amount']->plus($amount);
            }
        }

        $stayParts = array_values(array_map(fn (array $part): StayPricePart => new StayPricePart(
            (new RatePlanPart)->forceFill(['id' => $part['booked']->rate_plan_part_id, ...$part['booked']->only(['name', 'charge_item_id', 'position'])]),
            Money::max($part['amount'], Money::zero($currency)),
        ), $parts));
        $of = Money::max(
            Money::sum(...$this->packagePriceParts->afterInclusions($prices, $inclusions, $guests, $firstNights)),
            Money::sum(Money::zero($currency), ...array_map(fn (StayPricePart $part): Money => $part->amount, $stayParts)),
        );
        $split = $this->packagePriceParts->split($prices, $stayParts, $of, $inclusions, $guests, $firstNights);

        return $open->values()->mapWithKeys(fn (UnitNight $night, int $index): array => [$night->id => $split[$index]])->all();
    }

    /**
     * A package line for each unit, with `$changedId`'s party replaced by the new one.
     *
     * @param  Collection<int, ReservationUnit>  $units
     * @param  list<int>  $childAges
     * @return list<PackageLineInputData>
     */
    private function lines(Collection $units, ?int $changedId, int $adults, array $childAges): array
    {
        $lines = [];

        foreach ($units as $each) {
            $lines[] = $each->id === $changedId
                ? new PackageLineInputData(roomTypeId: $each->room_type_id, adults: $adults, childAges: $childAges)
                : new PackageLineInputData(roomTypeId: $each->room_type_id, adults: $each->adults, childAges: array_values(array_map(intval(...), $each->childAges->pluck('age')->all())));
        }

        return $lines;
    }

    /**
     * The package's first day, which its price is read for: the earliest stay of the package (its lodges and third-party
     * hotels), or the unit's arrival when the package was booked on the booking form.
     */
    private function packageStart(ReservationUnit $unit): CarbonImmutable
    {
        $stay = PackageStay::query()->where('reservation_id', $unit->reservation_id)->first();

        if ($stay === null) {
            return $unit->arrival_date->toImmutable();
        }

        $starts = array_filter([
            ReservationUnit::query()->whereIn('reservation_id', PackageStay::query()->where('package_group_id', $stay->package_group_id)->select('reservation_id'))->min('arrival_date'),
            PackageExternalLeg::query()->where('selling_reservation_id', $stay->selling_reservation_id)->min('arrival_date'),
        ]);

        return $starts === [] ? $unit->arrival_date->toImmutable() : CarbonImmutable::parse(min($starts));
    }
}
