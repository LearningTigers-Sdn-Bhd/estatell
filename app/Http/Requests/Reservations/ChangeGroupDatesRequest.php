<?php

namespace App\Http\Requests\Reservations;

use App\Actions\FrontDesk\StayChoices;
use App\Enums\PermissionEnum;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Change dates for several units and its preview: the picked units, the dates and the override reason. With
 * `keep_arrival` each unit keeps its own arrival and only the departure changes.
 */
class ChangeGroupDatesRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the shape is checked here. `ChangeGroupDates` ignores ids of other reservations.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'unit_ids' => ['required', 'array', 'min:1', 'max:200'],
            'unit_ids.*' => ['integer'],
            'keep_arrival' => ['boolean'],
            'arrival_date' => [Rule::requiredIf(! $this->boolean('keep_arrival')), 'nullable', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d'],
            'restriction_override_reason' => ['nullable', 'string', 'max:500'],
            'stay_choices' => ['array', 'max:200'],
            'stay_choices.*.kind' => ['required', 'in:activity,add_on'],
            'stay_choices.*.id' => ['required', 'integer'],
            'stay_choices.*.outcome' => ['required', 'in:move,keep,cancel,remove'],
            'stay_choices.*.date' => ['nullable', 'required_if:stay_choices.*.outcome,move', 'date_format:Y-m-d'],
            'stay_choices.*.overbook' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_ids.required' => __('Pick at least one unit.'),
            'unit_ids.min' => __('Pick at least one unit.'),
        ];
    }

    /**
     * @return list<int>
     */
    public function unitIds(): array
    {
        return array_values(array_map(intval(...), (array) $this->input('unit_ids')));
    }

    public function arrival(): ?CarbonImmutable
    {
        return $this->boolean('keep_arrival') ? null : CarbonImmutable::parse($this->string('arrival_date')->toString())->startOfDay();
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('departure_date')->toString())->startOfDay();
    }

    /**
     * Only a user with `rates.override-restrictions` can pass the reason.
     */
    public function restrictionOverrideReason(): ?string
    {
        return filled($this->input('restriction_override_reason')) && $this->user()->can(PermissionEnum::RatesOverrideRestrictions->value)
            ? $this->string('restriction_override_reason')->toString()
            : null;
    }

    /**
     * What staff picked for the activities and add-ons the change touches, or null for none. Activity rows count only
     * for a user with `facilities.book`.
     */
    public function stayChoices(): ?StayChoices
    {
        /** @var array<int, array{kind?: string, id?: int|string, outcome?: string, date?: ?string, overbook?: bool|string|int}> $rows */
        $rows = (array) $this->input('stay_choices', []);

        return StayChoices::fromInput($rows, (bool) $this->user()?->can(PermissionEnum::FacilitiesBook->value));
    }
}
