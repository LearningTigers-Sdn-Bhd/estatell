<?php

namespace App\Http\Requests\Guests;

use App\Services\Guests\GuestDifferences;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkGuestRequest extends FormRequest
{
    /**
     * The `can:guests.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `choices` says for each differing detail whose value stays. `LinkGuests` checks the other guest.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'other_guest_id' => ['required', 'integer'],
            'choices' => ['nullable', 'array:'.implode(',', array_keys(GuestDifferences::DETAILS))],
            'choices.*' => ['required', Rule::in([GuestDifferences::HERE, GuestDifferences::THERE])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function choices(): array
    {
        return $this->validated('choices') ?? [];
    }
}
