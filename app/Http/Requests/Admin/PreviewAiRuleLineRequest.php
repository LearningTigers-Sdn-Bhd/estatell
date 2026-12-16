<?php

namespace App\Http\Requests\Admin;

use App\Services\AiAssistant\AiRuleInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One rule as it is on the canvas, for the "The AI will read" preview. The `can:admin` route middleware authorizes it.
 *
 * @phpstan-import-type RuleInput from AiRuleInput
 */
class PreviewAiRuleLineRequest extends FormRequest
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
            'rule' => ['required', 'array'],
            ...$this->ruleShapeRules('rule'),
        ];
    }

    /**
     * @return RuleInput
     */
    public function canvasRule(): array
    {
        return $this->validated('rule');
    }
}
