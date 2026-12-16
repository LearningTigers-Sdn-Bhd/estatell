<?php

namespace App\Http\Requests\Admin;

use App\Models\AiTemplate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The `can:admin` route middleware authorizes this request.
 */
class StoreAiTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'copy_from_id' => ['required', 'integer', 'exists:ai_templates,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'copy_from_id' => __('template to copy'),
        ];
    }

    public function source(): AiTemplate
    {
        return AiTemplate::query()->findOrFail($this->integer('copy_from_id'));
    }
}
