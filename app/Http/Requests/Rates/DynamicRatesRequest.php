<?php

namespace App\Http\Requests\Rates;

use App\Features\MarketCalendar as MarketCalendarFeature;
use App\Models\MarketCalendar;
use App\Models\Property;
use App\Models\RoomType;
use App\Services\Property\PropertyToday;
use App\Services\Rates\DynamicRates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Laravel\Pennant\Feature;

/**
 * The dynamic rates of the property. While they are off the tiers and picks may be empty, so a hotel can switch off
 * without finishing them. While Holidays and events is off for the property, holidays are ignored and the saved ones stay.
 * The route middleware authorizes this request.
 */
class DynamicRatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        $list = $this->boolean('enabled') ? ['required', 'array', 'min:1'] : ['present', 'array'];

        $calendars = $this->takesHolidays() ? app(DynamicRates::class)->selectableCalendars($property, app(PropertyToday::class)->date($property)) : null;
        $hasHolidays = $calendars !== null && $this->collect('holidays')->isNotEmpty();

        return [
            'enabled' => ['required', 'boolean'],
            'tiers' => [...($hasHolidays ? ['present', 'array'] : $list), 'max:10'],
            'tiers.*.occupancy_from' => ['required', 'integer', 'between:0,100', 'distinct'],
            'tiers.*.percent' => ['required', 'decimal:0,2', 'between:-90,300'],
            ...($calendars === null ? [] : [
                'holidays' => ['present', 'array', 'max:50'],
                'holidays.*.calendar_id' => ['required', 'integer', Rule::in($calendars->pluck('id')->all())],
                'holidays.*.date_id' => ['nullable', 'integer', Rule::in($calendars->flatMap(fn (MarketCalendar $calendar): Collection => $calendar->dates->pluck('id'))->all())],
                'holidays.*.percent' => ['required', 'decimal:0,2', 'between:-90,300'],
            ]),
            'rate_plan_ids' => $list,
            'rate_plan_ids.*' => ['integer', Rule::in(app(DynamicRates::class)->selectablePlans($property)->pluck('id')->all())],
            'room_type_ids' => $list,
            'room_type_ids.*' => ['integer', Rule::in(RoomType::query()->where('property_id', $property->id)->active()->pluck('id')->all())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tiers.required' => __('Add at least one tier or holiday, or turn dynamic rates off.'),
            'tiers.*.occupancy_from.required' => __('Enter an occupancy from 0 to 100.'),
            'tiers.*.occupancy_from.integer' => __('Enter an occupancy from 0 to 100.'),
            'tiers.*.occupancy_from.between' => __('Enter an occupancy from 0 to 100.'),
            'tiers.*.occupancy_from.distinct' => __('Two tiers start at the same occupancy.'),
            'tiers.*.percent.required' => __('Enter a percentage.'),
            'tiers.*.percent.decimal' => __('Enter a percentage with at most 2 decimals.'),
            'tiers.*.percent.between' => __('A price can go down by at most 90% and up by at most 300%.'),
            'holidays.*.calendar_id.required' => __('Pick a calendar.'),
            'holidays.*.calendar_id.in' => __('This calendar is no longer available. Refresh the page and try again.'),
            'holidays.*.date_id.in' => __('This date is over or was removed. Pick another one.'),
            'holidays.*.percent.required' => __('Enter a percentage.'),
            'holidays.*.percent.decimal' => __('Enter a percentage with at most 2 decimals.'),
            'holidays.*.percent.between' => __('A price can go down by at most 90% and up by at most 300%.'),
            'rate_plan_ids.required' => __('Pick at least one rate plan.'),
            'rate_plan_ids.*.in' => __('A picked rate plan cannot use dynamic rates. Refresh the page and try again.'),
            'room_type_ids.required' => __('Pick at least one room type.'),
            'room_type_ids.*.in' => __('A picked room type is no longer active. Refresh the page and try again.'),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->takesHolidays() || $validator->errors()->isNotEmpty()) {
                return;
            }

            $seen = [];

            foreach ($this->input('holidays') as $index => $row) {
                $key = isset($row['date_id']) ? 'date-'.$row['date_id'] : 'calendar-'.$row['calendar_id'];

                if (isset($seen[$key])) {
                    $validator->errors()->add("holidays.{$index}.calendar_id", __('This holiday or calendar is already in the list.'));
                }

                $seen[$key] = true;
            }
        }];
    }

    /**
     * Null while Holidays and events is off for the property, which keeps the saved ones.
     *
     * @return list<array{market_calendar_id: int|null, market_date_id: int|null, percent: string}>|null
     */
    public function holidays(): ?array
    {
        if (! $this->takesHolidays()) {
            return null;
        }

        return array_values(array_map(fn (array $row): array => [
            'market_calendar_id' => isset($row['date_id']) ? null : (int) $row['calendar_id'],
            'market_date_id' => isset($row['date_id']) ? (int) $row['date_id'] : null,
            'percent' => (string) $row['percent'],
        ], $this->validated('holidays') ?? []));
    }

    private function takesHolidays(): bool
    {
        return Feature::for($this->route('property'))->active(MarketCalendarFeature::class);
    }

    /**
     * @return list<array{occupancy_from: int, percent: string}>
     */
    public function tiers(): array
    {
        return array_values(array_map(fn (array $tier): array => [
            'occupancy_from' => (int) $tier['occupancy_from'],
            'percent' => (string) $tier['percent'],
        ], $this->validated('tiers') ?? []));
    }

    /**
     * @return list<int>
     */
    public function ids(string $key): array
    {
        return array_values(array_unique(array_map(intval(...), $this->validated($key) ?? [])));
    }
}
