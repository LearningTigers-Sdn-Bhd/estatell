<?php

namespace App\Http\Requests\Rates;

use App\Models\Property;
use App\Models\RoomType;
use App\Services\Rates\DynamicRates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The dynamic rates of the property. While they are off the tiers and picks may be empty, so a hotel can switch off
 * without finishing them. The route middleware authorizes this request.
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

        return [
            'enabled' => ['required', 'boolean'],
            'tiers' => [...$list, 'max:10'],
            'tiers.*.occupancy_from' => ['required', 'integer', 'between:0,100', 'distinct'],
            'tiers.*.percent' => ['required', 'decimal:0,2', 'between:-90,300'],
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
            'tiers.required' => __('Add at least one tier, or turn dynamic rates off.'),
            'tiers.*.occupancy_from.required' => __('Enter an occupancy from 0 to 100.'),
            'tiers.*.occupancy_from.integer' => __('Enter an occupancy from 0 to 100.'),
            'tiers.*.occupancy_from.between' => __('Enter an occupancy from 0 to 100.'),
            'tiers.*.occupancy_from.distinct' => __('Two tiers start at the same occupancy.'),
            'tiers.*.percent.required' => __('Enter a percentage.'),
            'tiers.*.percent.decimal' => __('Enter a percentage with at most 2 decimals.'),
            'tiers.*.percent.between' => __('A price can go down by at most 90% and up by at most 300%.'),
            'rate_plan_ids.required' => __('Pick at least one rate plan.'),
            'rate_plan_ids.*.in' => __('A picked rate plan cannot use dynamic rates. Refresh the page and try again.'),
            'room_type_ids.required' => __('Pick at least one room type.'),
            'room_type_ids.*.in' => __('A picked room type is no longer active. Refresh the page and try again.'),
        ];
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
