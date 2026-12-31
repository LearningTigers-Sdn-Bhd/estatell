<?php

namespace App\Http\Requests\Facilities;

use App\Enums\CompanyStatus;
use App\Enums\PermissionEnum;
use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The Active company or agent that pays for a walk-in's tour (`company_id`, with `company.view`), shared by the save
 * and by the tours offered to it. See docs/09-packages/05-day-packages.md#book-a-tour-for-a-walk-in.
 */
trait ReadsTourCompany
{
    /** The company picked, or null when the guest pays. */
    public function companyId(): ?int
    {
        return $this->filled('company_id') ? $this->integer('company_id') : null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function companyRules(): array
    {
        $property = $this->route('property');

        return [
            'company_id' => [
                Rule::prohibitedIf(! $this->user()->can(PermissionEnum::CompanyView->value)),
                'nullable',
                'integer',
                Rule::exists('companies', 'id')->where('property_id', $property instanceof Property ? $property->id : null)->where('status', CompanyStatus::Active->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function companyMessages(): array
    {
        return ['company_id.exists' => __('Choose an active company.')];
    }
}
