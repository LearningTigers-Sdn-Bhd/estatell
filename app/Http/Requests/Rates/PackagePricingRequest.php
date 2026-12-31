<?php

namespace App\Http\Requests\Rates;

use App\Enums\PackageUnit;
use App\Enums\Weekday;
use App\Models\RatePlan;
use App\Services\Packages\PackagePriceOverlap;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PackagePricingRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var RatePlan $ratePlan */
        $ratePlan = $this->route('ratePlan');

        return [
            'prices' => ['present', 'array', 'max:200'],
            'prices.*.id' => ['nullable', 'integer', 'distinct'],
            'prices.*.room_type_id' => $ratePlan->fixed_nights === 0
                ? ['prohibited']
                : ['required', 'integer', Rule::in($ratePlan->roomTypes()->pluck('room_types.id')->all())],
            'prices.*.arrival_from' => ['required', 'date_format:Y-m-d'],
            'prices.*.arrival_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:prices.*.arrival_from'],
            'prices.*.amount' => ['required', 'decimal:0,2', 'numeric', 'min:0', 'max:9999999999.99'],
            'prices.*.min_pax' => ['nullable', 'integer', 'between:1,99'],
            'prices.*.max_pax' => ['nullable', 'integer', 'between:1,99'],
            'prices.*.min_guests' => ['nullable', 'integer', 'between:1,99'],
            'prices.*.child_amounts' => ['nullable', 'array', 'max:10'],
            'prices.*.child_amounts.*.property_age_group_id' => ['required', 'integer', Rule::exists('property_age_groups', 'id')->where('property_id', $ratePlan->property_id)],
            'prices.*.child_amounts.*.amount' => ['nullable', 'decimal:0,2', 'numeric', 'min:0', 'max:9999999999.99'],
            'package_unit' => ['nullable', Rule::enum(PackageUnit::class)],
            'room_type_ids' => ['sometimes', 'array'],
            'room_type_ids.*' => ['integer'],
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['distinct', Rule::enum(Weekday::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'weekdays.required' => __('Pick at least one arrival day.'),
            'weekdays.min' => __('Pick at least one arrival day.'),
            'prices.*.room_type_id.in' => __('This plan does not sell that room type.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'prices.*.arrival_from' => __('first arrival date'),
            'prices.*.arrival_to' => __('last arrival date'),
            'prices.*.amount' => __('price'),
            'prices.*.min_pax' => __('fewest guests'),
            'prices.*.max_pax' => __('most guests'),
            'prices.*.min_guests' => __('fewest in room'),
            'prices.*.child_amounts.*.amount' => __('child price'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ($this->prices() as $index => $price) {
                    if ($price['min_pax'] !== null && $price['max_pax'] !== null && $price['min_pax'] > $price['max_pax']) {
                        $validator->errors()->add("prices.{$index}.max_pax", __('The most guests must be at least the fewest.'));

                        return;
                    }
                }

                $overlap = app(PackagePriceOverlap::class)->firstOverlap($this->prices());

                if ($overlap !== null) {
                    $validator->errors()->add("prices.{$overlap}.arrival_from", __('This period overlaps another period of the same room type for the same number of guests.'));
                }
            },
        ];
    }

    /**
     * A child amount left empty is not stored, so the plan's child price applies to that age group.
     *
     * @return list<array{id: int|null, room_type_id: int|null, arrival_from: string, arrival_to: string, min_pax: int|null, max_pax: int|null, min_guests: int|null, amount: string, child_amounts: array<int, string>}>
     */
    public function prices(): array
    {
        return array_map(
            fn (array $price): array => [
                'id' => isset($price['id']) ? (int) $price['id'] : null,
                'room_type_id' => isset($price['room_type_id']) ? (int) $price['room_type_id'] : null,
                'arrival_from' => $price['arrival_from'],
                'arrival_to' => $price['arrival_to'],
                'min_pax' => isset($price['min_pax']) ? (int) $price['min_pax'] : null,
                'max_pax' => isset($price['max_pax']) ? (int) $price['max_pax'] : null,
                'min_guests' => isset($price['min_guests']) ? (int) $price['min_guests'] : null,
                'amount' => (string) $price['amount'],
                'child_amounts' => $this->childAmounts($price['child_amounts'] ?? []),
            ],
            array_values($this->validated('prices')),
        );
    }

    /**
     * The typed child amounts of one row by age group id; an empty amount is left out.
     *
     * @param  array<int, array{property_age_group_id: int|string, amount?: string|int|float|null}>  $children
     * @return array<int, string>
     */
    private function childAmounts(array $children): array
    {
        $amounts = [];

        foreach ($children as $child) {
            if (isset($child['amount']) && $child['amount'] !== '') {
                $amounts[(int) $child['property_age_group_id']] = (string) $child['amount'];
            }
        }

        return $amounts;
    }

    /**
     * The room types the page showed, or null when it did not say.
     *
     * @return list<int>|null
     */
    public function shownRoomTypeIds(): ?array
    {
        $ids = $this->validated('room_type_ids');

        return $ids === null ? null : array_map(intval(...), array_values($ids));
    }

    /**
     * @return list<string>
     */
    public function weekdays(): array
    {
        return array_values($this->validated('weekdays'));
    }
}
