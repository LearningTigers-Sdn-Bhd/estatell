<?php

namespace App\Http\Requests\Facilities;

use App\Enums\CompanyStatus;
use App\Enums\PermissionEnum;
use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Book a tour for a walk-in: the Book tour fields without an owner or Charge to, the walk-in's name and phone, and the
 * Active company or agent that pays, if any (`company_id`, with `company.view`). The `can:facilities.book`,
 * `can:events.manage` and `can:guests.manage` route middleware authorize the rest.
 * See docs/09-packages/05-day-packages.md#book-a-tour-for-a-walk-in.
 */
class WalkInTourRequest extends TourRequest
{
    use ReadsWalkInGuest;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            ...Arr::except(parent::rules(), ['event_id', 'reservation_id', 'charge_to']),
            ...$this->guestRules(),
            'company_id' => [
                Rule::prohibitedIf(! $this->user()->can(PermissionEnum::CompanyView->value)),
                'nullable',
                'integer',
                Rule::exists('companies', 'id')->where('property_id', $property->id)->where('status', CompanyStatus::Active->value),
            ],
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
            'company_id.exists' => __('Choose an active company.'),
        ];
    }

    public function companyId(): ?int
    {
        return $this->filled('company_id') ? $this->integer('company_id') : null;
    }
}
