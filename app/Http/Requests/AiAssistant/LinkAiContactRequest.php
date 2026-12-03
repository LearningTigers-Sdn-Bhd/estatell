<?php

namespace App\Http\Requests\AiAssistant;

use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

class LinkAiContactRequest extends FormRequest
{
    /**
     * The `can:guests.manage` route middleware authorizes this request.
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
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'guest_id' => ['required', 'integer', Rule::exists('guests', 'id')->where('property_id', $property->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['guest_id.required' => __('Select a guest.')];
    }
}
