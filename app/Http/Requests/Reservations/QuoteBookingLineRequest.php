<?php

namespace App\Http\Requests\Reservations;

use App\Data\Reservations\NewAddOnData;
use App\Enums\StayType;
use App\Services\Rates\QuoteParty;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuoteBookingLineRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` route middleware authorizes this request.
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
        return [
            'room_type_id' => ['required', 'integer'],
            'rate_plan_id' => ['required', 'integer'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'stay_type' => ['nullable', Rule::enum(StayType::class)],
            'departure_date' => ['required_unless:stay_type,day_use', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['required_if:stay_type,day_use', 'nullable', 'date_format:H:i'],
            'hours' => ['required_if:stay_type,day_use', 'nullable', 'integer', 'between:1,24'],
            // A child's own bed in a dorm has no adult; anything else needs one.
            'adults' => ['required', 'integer', $this->filled('child_ages') ? 'min:0' : 'min:1', 'max:99'],
            'child_ages' => ['nullable', 'array', 'max:20'],
            'child_ages.*' => ['integer', 'between:0,17'],
            'beds' => ['nullable', 'integer', 'min:1', 'max:99'],
            'whole_room' => ['nullable', 'boolean'],
            'override_total' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'add_ons' => ['nullable', 'array', 'max:20'],
            'add_ons.*.charge_item_id' => ['required', 'integer'],
            'add_ons.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'add_ons.*.unit_amount' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'add_ons.*.service_date' => ['nullable', 'date_format:Y-m-d'],
            'party' => ['nullable', 'array'],
            'party.adults' => ['required_with:party', 'integer', 'min:1', 'max:999'],
            'party.child_ages' => ['nullable', 'array', 'max:200'],
            'party.child_ages.*' => ['integer', 'between:0,17'],
        ];
    }

    /**
     * Every guest of the booking on this line's package plan, which picks a pax tier. Null prices the line on its own.
     */
    public function party(): ?QuoteParty
    {
        $party = $this->validated('party');

        return is_array($party) && isset($party['adults'])
            ? new QuoteParty((int) $party['adults'], array_values(array_map(intval(...), $party['child_ages'] ?? [])))
            : null;
    }

    public function isDayUse(): bool
    {
        return $this->input('stay_type') === StayType::DayUse->value;
    }

    /**
     * @return list<NewAddOnData>
     */
    public function addOns(): array
    {
        return array_values(array_map(fn (array $addOn): NewAddOnData => new NewAddOnData(
            chargeItemId: (int) $addOn['charge_item_id'],
            quantity: isset($addOn['quantity']) ? (int) $addOn['quantity'] : null,
            unitAmount: $addOn['unit_amount'] ?? null,
            serviceDate: isset($addOn['service_date']) ? CarbonImmutable::parse($addOn['service_date']) : null,
        ), $this->validated('add_ons') ?? []));
    }
}
