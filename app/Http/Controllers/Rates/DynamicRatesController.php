<?php

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SaveDynamicRates;
use App\Data\Property\CurrencyData;
use App\Data\Rates\DynamicRateCalendarData;
use App\Data\Rates\DynamicRateChoiceData;
use App\Data\Rates\DynamicRateNightData;
use App\Data\Rates\DynamicRatePricesData;
use App\Data\Rates\DynamicRatesData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\DynamicRatesRequest;
use App\Models\Property;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\Property\PropertyToday;
use App\Services\Rates\DynamicRates;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Prices that follow the occupancy of each room type, and the holidays and events. See docs/08-rates/06-dynamic-rates.md.
 */
class DynamicRatesController extends Controller
{
    private const int PREVIEW_NIGHTS = 14;

    public function edit(Property $property, DynamicRates $dynamicRates, PropertyToday $propertyToday): Response
    {
        $plans = $dynamicRates->selectablePlans($property)->ordered()->get();
        $roomTypes = $property->roomTypes()->active()->ordered()->get();
        $settings = $property->dynamicRateSetting()->with(['tiers', 'holidays.marketDate', 'ratePlans', 'roomTypes'])->first();

        $today = $propertyToday->date($property);
        $calendars = $dynamicRates->selectableCalendars($property, $today);
        $lastNight = $today->addDays(self::PREVIEW_NIGHTS - 1);

        return Inertia::render('rates/dynamic', [
            'dynamicRates' => DynamicRatesData::fromModel($settings, array_values($plans->modelKeys()), array_values($roomTypes->modelKeys()), $calendars),
            'ratePlans' => DynamicRateChoiceData::collect($plans->map(DynamicRateChoiceData::fromModel(...))->values()),
            'roomTypes' => DynamicRateChoiceData::collect($roomTypes->map(DynamicRateChoiceData::fromModel(...))->values()),
            'calendars' => DynamicRateCalendarData::collect($calendars->map(DynamicRateCalendarData::fromModel(...))->values()),
            'nights' => $this->nights($dynamicRates->occupancy($roomTypes, $today, $lastNight), $today),
            'prices' => $this->savedPrices($plans, $roomTypes, $today, $lastNight),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    public function update(DynamicRatesRequest $request, Property $property, SaveDynamicRates $saveDynamicRates): RedirectResponse
    {
        $saveDynamicRates($request->user(), $property, $request->boolean('enabled'), $request->tiers(), $request->holidays(), $request->ids('rate_plan_ids'), $request->ids('room_type_ids'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Dynamic rates saved.')]);

        return back();
    }

    /**
     * @param  array<int, array<string, int>>  $occupancy  Percent by room type id, then by date
     * @return list<DynamicRateNightData>
     */
    private function nights(array $occupancy, CarbonInterface $today): array
    {
        return array_map(function (int $offset) use ($occupancy, $today): DynamicRateNightData {
            $date = $today->toImmutable()->addDays($offset)->toDateString();

            return new DynamicRateNightData($date, array_map(fn (array $percents): int => $percents[$date], $occupancy));
        }, range(0, self::PREVIEW_NIGHTS - 1));
    }

    /**
     * The saved prices of the preview nights, for each plan in each room type that has any. The browser works out the
     * new prices, so staff see an edit before they save it.
     *
     * @param  Collection<int, RatePlan>  $plans
     * @param  Collection<int, RoomType>  $roomTypes
     * @return list<DynamicRatePricesData>
     */
    private function savedPrices(Collection $plans, Collection $roomTypes, CarbonInterface $from, CarbonInterface $to): array
    {
        $rates = Rate::query()
            ->whereIn('rate_plan_id', $plans->modelKeys())
            ->whereIn('room_type_id', $roomTypes->modelKeys())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereNotNull('amount')
            ->orderBy('date')
            ->get()
            ->groupBy(fn (Rate $rate): string => $rate->room_type_id.'-'.$rate->rate_plan_id);
        $prices = [];

        foreach ($roomTypes as $roomType) {
            foreach ($plans as $plan) {
                $amounts = $rates->get($roomType->id.'-'.$plan->id)?->mapWithKeys(fn (Rate $rate): array => [$rate->date->toDateString() => (string) $rate->amount])->all() ?? [];

                if ($amounts !== []) {
                    $prices[] = new DynamicRatePricesData($plan->id, $roomType->id, $roomType->name.', '.$plan->name, $amounts);
                }
            }
        }

        return $prices;
    }
}
