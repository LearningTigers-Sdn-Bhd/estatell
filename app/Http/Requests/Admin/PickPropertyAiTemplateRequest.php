<?php

namespace App\Http\Requests\Admin;

use App\Models\AiTemplate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Put a property's AI rules draft on another template. The `can:admin` route middleware authorizes this request.
 */
class PickPropertyAiTemplateRequest extends FormRequest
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
            'ai_template_id' => ['required', 'integer', Rule::exists(AiTemplate::class, 'id')],
            'draft_updated_at' => ['nullable', 'string'],
        ];
    }

    public function template(): AiTemplate
    {
        return AiTemplate::query()->findOrFail($this->integer('ai_template_id'));
    }
}
