<?php

namespace App\Http\Requests\Rates;

use App\Models\MarketCalendar;
use App\Models\Property;
use App\Services\Property\MalaysianStates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a holiday or event or change one: in a shared calendar on the admin route, or on the property's route in its own
 * calendar or a shared one that takes dates of properties. The route middleware authorizes this request.
 */
class MarketDateRequest extends FormRequest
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
        return [
            'market_calendar_id' => ['required', 'integer', Rule::exists('market_calendars', 'id')->where(fn (Builder $query): Builder => $this->property() === null
                ? $query->whereNull('property_id')
                : $query->where(fn (Builder $query): Builder => $query->where('property_id', $this->property()->id)->orWhere('takes_property_dates', true)))],
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2101-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:2101-01-01'],
            'city' => ['nullable', 'string', 'max:100'],
            'may_change' => ['required', 'boolean'],
            'states' => ['present', 'array', 'list'],
            'states.*' => ['string', 'distinct', Rule::in(MalaysianStates::names())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'market_calendar_id.*' => __('Choose a calendar.'),
            'starts_on.required' => __('Pick the dates.'),
        ];
    }

    /** The property on its own route, null on the admin route. */
    public function property(): ?Property
    {
        $property = $this->route('property');

        return $property instanceof Property ? $property : null;
    }

    public function calendar(): MarketCalendar
    {
        return MarketCalendar::query()->findOrFail($this->integer('market_calendar_id'));
    }

    /**
     * @return array{name: string, starts_on: string, ends_on: string, city: string|null, may_change: bool}
     */
    public function dateAttributes(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'starts_on' => $this->string('starts_on')->toString(),
            'ends_on' => $this->string('ends_on')->toString(),
            'city' => $this->validated('city'),
            'may_change' => $this->boolean('may_change'),
        ];
    }

    /**
     * None for a property's own date: it always counts for that property.
     *
     * @return list<string>
     */
    public function states(): array
    {
        return $this->property() === null ? array_values($this->validated('states')) : [];
    }
}
