<?php

namespace App\Services\Packages;

use App\Data\Packages\PackageLineInputData;
use App\Enums\PackageDropOutPricing;
use App\Enums\UnitStatus;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\ReservationUnit;
use App\Models\UnitNight;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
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

    public function __construct(private PackagePriceQuote $priceQuote) {}

    /**
     * The new amount of each package night by night id (empty when the price stays), a refusal, or null when the unit
     * is not on a package plan.
     *
     * @param  Collection<int, UnitNight>  $nights  The unit's nights.
     * @param  Collection<string, mixed>  $charged  The keys `night:{id}` of the charged nights.
     * @param  list<int>  $childAges
     * @return array{amounts: array<int, string>, refusal: string|null, detail?: string|null}|null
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
            'refusal' => null,
        ];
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
