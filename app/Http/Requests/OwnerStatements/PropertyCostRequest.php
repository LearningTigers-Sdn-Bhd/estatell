<?php

namespace App\Http\Requests\OwnerStatements;

use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PropertyCostCategory;
use App\Models\Property;
use App\Models\PropertyCost;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PropertyCostRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        $cost = $this->route('propertyCost');
        $categories = array_column(array_filter(PropertyCostCategory::optionsFor($property), fn (array $option): bool => ! $option['hidden']), 'value');

        if ($cost instanceof PropertyCost) {
            // A cost keeps its category after the property turned it off.
            $categories[] = $cost->category;
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'category' => ['bail', 'required', 'string', Rule::in($categories)],
            'amount' => ['required', 'string', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', 'not_regex:/\A0+(?:\.0+)?\z/'],
            'recurrence' => ['required', Rule::enum(CostRecurrence::class)],
            'starts_on' => ['required', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-/'],
            'ends_on' => ['nullable', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-/', 'prohibited_unless:recurrence,monthly'],
            'scope' => ['required', Rule::enum(CostScope::class)],
            'room_ids' => ['sometimes', 'array', 'list'],
            'room_ids.*' => ['bail', 'required', 'integer', 'distinct', Rule::exists('rooms', 'id')->where('property_id', $property->id)],
            'allocation' => ['required', Rule::enum(CostAllocation::class)],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'category.in' => __('Choose a category from the list.'),
            'amount.regex' => __('Enter a positive amount with up to 10 whole digits and 2 decimal places.'),
            'amount.not_regex' => __('Enter an amount greater than zero.'),
            'room_ids.*.exists' => __('Choose units from this property.'),
        ];
    }

    /** @return array{name: string, category: string, amount: string, recurrence: string, starts_on: string, ends_on: ?string, scope: string, allocation: string, notes: ?string} */
    public function details(): array
    {
        $endsOn = $this->validated('ends_on');

        return [
            'name' => $this->validated('name'),
            'category' => $this->validated('category'),
            'amount' => $this->validated('amount'),
            'recurrence' => $this->validated('recurrence'),
            'starts_on' => $this->validated('starts_on').'-01',
            'ends_on' => $endsOn === null ? null : CarbonImmutable::parse($endsOn.'-01')->endOfMonth()->toDateString(),
            'scope' => $this->validated('scope'),
            'allocation' => $this->validated('allocation'),
            'notes' => $this->validated('notes'),
        ];
    }

    /** @return list<int> */
    public function roomIds(): array
    {
        return array_values(array_map(intval(...), $this->validated('room_ids', [])));
    }
}
