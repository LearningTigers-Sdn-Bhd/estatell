<?php

namespace App\Services\OwnerStatements;

use App\Data\OwnerStatements\PropertyCostCategoryTotalData;
use App\Data\OwnerStatements\PropertyCostSummaryData;
use App\Data\OwnerStatements\PropertyCostTrendPointData;
use App\Data\OwnerStatements\PropertyCostUnitTotalData;
use App\Enums\CostRecurrence;
use App\Enums\OwnerRevenueBase;
use App\Enums\PropertyCostCategory;
use App\Models\Property;
use App\Models\Room;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a property spends in a month, from the same rule as `PropertyCost::scopeAppliesToMonth`: a one-off counts in its
 * own month, a monthly cost from its first month until its last. Amounts are the whole cost, not a unit's share.
 */
class PropertyCostSummary
{
    private const TREND_MONTHS = 12;

    public function __construct(private readonly CostAllocator $allocator) {}

    public function __invoke(Property $property, CarbonImmutable $month): PropertyCostSummaryData
    {
        $costs = $property->propertyCosts()->active()->toBase()
            ->get(['category', 'amount', 'recurrence', 'starts_on', 'ends_on']);

        // The trend starts at the first month with a cost, so a young property does not show a year of empty bars.
        $earliest = $costs->isEmpty() ? $month : CarbonImmutable::parse(substr((string) $costs->min('starts_on'), 0, 10))->startOfMonth();

        $trend = [];
        for ($i = self::TREND_MONTHS - 1; $i >= 0; $i--) {
            $point = $month->subMonths($i);
            if ($point < $earliest && $i > 0) {
                continue;
            }
            $applying = $this->applying($costs, $point);
            $trend[] = new PropertyCostTrendPointData(
                month: $point->format('Y-m'),
                label: $point->translatedFormat('M Y'),
                recurring: $this->sum($applying->where('recurrence', CostRecurrence::Monthly->value)),
                oneOff: $this->sum($applying->where('recurrence', CostRecurrence::Once->value)),
            );
        }

        $applying = $this->applying($costs, $month);
        $categories = [];
        foreach ($applying->pluck('category')->uniqueStrict() as $category) {
            $label = PropertyCostCategory::tryFrom($category)?->label() ?? $category;
            $categories[] = new PropertyCostCategoryTotalData($category, $label, $this->sum($applying->whereStrict('category', $category)));
        }
        usort($categories, fn ($a, $b) => BigDecimal::of($b->amount)->compareTo($a->amount) ?: strcmp($a->label, $b->label));

        return new PropertyCostSummaryData(
            month: $month->format('Y-m'),
            total: $this->sum($applying),
            previousTotal: $this->sum($this->applying($costs, $month->subMonth())),
            recurring: $this->sum($applying->where('recurrence', CostRecurrence::Monthly->value)),
            oneOff: $this->sum($applying->where('recurrence', CostRecurrence::Once->value)),
            categories: $categories,
            trend: $trend,
            units: $this->units($property, $month),
        );
    }

    /**
     * What each unit carries of the month's costs, by the same split the owner statements use, over the whole month and
     * whoever owns the unit.
     *
     * @return list<PropertyCostUnitTotalData>
     */
    private function units(Property $property, CarbonImmutable $month): array
    {
        $context = $this->allocator->prepare($property->id, $month, OwnerRevenueBase::BeforeOta);
        $roomIds = array_keys(array_reduce($context->pools, fn (array $all, array $pool): array => $all + $pool, []));
        $windows = [];
        foreach ($roomIds as $roomId) {
            $windows[$roomId] = ['roomId' => $roomId, 'heldDays' => $month->daysInMonth];
        }

        $numbers = Room::query()->whereIn('id', $roomIds)->pluck('number', 'id');
        $units = [];
        foreach ($this->allocator->allocate($context, $windows) as $roomId => $lines) {
            $cents = array_reduce($lines, fn (BigInteger $sum, array $line): BigInteger => $sum->plus($line['cents']), BigInteger::zero());
            $units[] = new PropertyCostUnitTotalData($roomId, (string) $numbers[$roomId], (string) BigDecimal::ofUnscaledValue($cents, 2));
        }
        usort($units, fn ($a, $b) => BigDecimal::of($b->amount)->compareTo($a->amount) ?: strnatcmp($a->number, $b->number));

        return $units;
    }

    /**
     * @param  Collection<int, \stdClass>  $costs
     * @return Collection<int, \stdClass>
     */
    private function applying(Collection $costs, CarbonImmutable $month): Collection
    {
        $first = $month->startOfMonth()->toDateString();
        $last = $month->endOfMonth()->toDateString();

        return $costs->filter(fn ($cost): bool => substr($cost->starts_on, 0, 10) <= $last
            && ($cost->recurrence === CostRecurrence::Once->value
                ? substr($cost->starts_on, 0, 10) >= $first
                : ($cost->ends_on === null || substr($cost->ends_on, 0, 10) >= $first)));
    }

    /** @param Collection<int, \stdClass> $costs */
    private function sum(Collection $costs): string
    {
        return (string) $costs->reduce(fn (BigDecimal $carry, $cost): BigDecimal => $carry->plus((string) $cost->amount), BigDecimal::zero())->toScale(2);
    }
}
