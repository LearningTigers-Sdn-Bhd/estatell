<?php

namespace App\Http\Requests\Admin;

use App\Services\AiAssistant\AiRuleInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The whole canvas of an AI template. The `can:admin` route middleware authorizes this request.
 *
 * @phpstan-import-type SavedRuleInput from AiRuleInput
 */
class SaveAiTemplateDraftRequest extends FormRequest
{
    use ValidatesAiRuleInput;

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
            'rules' => ['present', 'array', 'max:200'],
            'rules.*.key' => ['required', 'uuid', 'distinct'],
            'rules.*.is_locked' => ['required', 'boolean'],
            ...$this->ruleShapeRules('rules.*'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ($this->input('rules', []) as $index => $rule) {
                    foreach (app(AiRuleInput::class)->problems($rule) as $problem) {
                        $validator->errors()->add("rules.{$index}", $problem);
                    }
                }
            },
        ];
    }

    /**
     * @return list<SavedRuleInput>
     */
    public function canvasRules(): array
    {
        return array_values($this->validated('rules'));
    }
}
