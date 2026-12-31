<?php

namespace App\Http\Requests\Facilities;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The company or agent paying for a walk-in's tour, if any, when the For step asks what the walk-in can book.
 */
class FacilityOwnerWalkInRequest extends FormRequest
{
    use ReadsTourCompany;

    /**
     * The `can:events.manage` and `can:guests.manage` route middleware authorize this request.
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
        return $this->companyRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->companyMessages();
    }
}
