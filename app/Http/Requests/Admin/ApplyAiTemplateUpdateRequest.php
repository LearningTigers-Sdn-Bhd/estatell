<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApplyAiTemplateUpdateRequest extends FormRequest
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
            'draft_updated_at' => ['nullable', 'string'],
            'keys' => ['present', 'array'],
            'keys.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function tickedKeys(): array
    {
        return array_values($this->array('keys'));
    }
}
