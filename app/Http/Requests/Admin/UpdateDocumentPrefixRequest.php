<?php

namespace App\Http\Requests\Admin;

use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Change a property's document prefix. Property code prefixes (ES and the partners') are refused, so a document number
 * is never mistaken for a property code.
 */
class UpdateDocumentPrefixRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['document_prefix' => Str::upper(trim((string) $this->input('document_prefix')))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'document_prefix' => [
                'bail',
                'required',
                'string',
                'regex:/\A[A-Z0-9]{2,6}\z/',
                'not_in:ES',
                Rule::unique('property_code_counters', 'prefix'),
                Rule::unique('property_document_prefix_histories', 'prefix')->whereNot('property_id', $property->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document_prefix.required' => __('Enter a prefix.'),
            'document_prefix.regex' => __('Use 2 to 6 letters or numbers.'),
            'document_prefix.not_in' => __('ES is reserved for property codes.'),
            'document_prefix.unique' => __('This prefix is already taken.'),
        ];
    }

    public function documentPrefix(): string
    {
        return $this->string('document_prefix')->toString();
    }
}
