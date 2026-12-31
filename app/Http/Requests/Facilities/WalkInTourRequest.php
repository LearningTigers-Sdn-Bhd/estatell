<?php

namespace App\Http\Requests\Facilities;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Book a tour for a walk-in: the Book tour fields without an owner or Charge to, the walk-in's name and phone, and the
 * Active company or agent that pays, if any (`company_id`, with `company.view`). The `can:facilities.book`,
 * `can:events.manage` and `can:guests.manage` route middleware authorize the rest.
 * See docs/09-packages/05-day-packages.md#book-a-tour-for-a-walk-in.
 */
class WalkInTourRequest extends TourRequest
{
    use ReadsTourCompany, ReadsWalkInGuest;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['event_id', 'reservation_id', 'charge_to']),
            ...$this->guestRules(),
            ...$this->companyRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            ...$this->guestMessages(),
            ...$this->companyMessages(),
        ];
    }
}
