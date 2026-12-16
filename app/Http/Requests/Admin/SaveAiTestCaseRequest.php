<?php

namespace App\Http\Requests\Admin;

use App\Actions\AiAssistant\SaveAiTestCase;
use App\Enums\AiPlace;
use App\Enums\AiTool;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A whole test case of an AI template. The `can:admin` route middleware authorizes it.
 *
 * @phpstan-import-type TestCaseInput from SaveAiTestCase
 * @phpstan-import-type TestTurnInput from SaveAiTestCase
 */
class SaveAiTestCaseRequest extends FormRequest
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
        $tool = Rule::enum(AiTool::class)->only(AiPlace::tryFrom((string) $this->string('place'))?->tools() ?? []);

        return [
            'updated_at' => ['nullable', 'string'],
            'name' => ['required', 'string', 'max:255'],
            'group_name' => ['required', 'string', 'max:255'],
            'place' => ['required', Rule::enum(AiPlace::class)->only(AiPlace::templatePlaces())],
            'teen_age_group' => ['required', 'boolean'],
            'max_quote_rooms' => ['nullable', 'integer', 'between:1,10'],
            'turns' => ['required', 'array', 'list', 'max:50'],
            'turns.*.message' => ['required', 'string', 'max:2000'],
            'turns.*.judge_rule' => ['present', 'nullable', 'string', 'max:2000'],
            'turns.*.must_use' => ['present', 'array', 'list'],
            'turns.*.must_use.*' => ['required', $tool],
            'turns.*.must_not_use' => ['present', 'array', 'list'],
            'turns.*.must_not_use.*' => ['required', $tool],
            'turns.*.says_one_of' => ['present', 'array', 'list', 'max:20'],
            'turns.*.says_one_of.*' => ['required', 'array', 'list', 'max:50'],
            'turns.*.says_one_of.*.*' => ['required', 'string', 'max:255'],
            'turns.*.never_says' => ['present', 'array', 'list', 'max:50'],
            'turns.*.never_says.*' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('case name'),
            'group_name' => __('group'),
            'turns.*.message' => __('guest message'),
            'turns.*.judge_rule' => __('good reply'),
            'turns.*.must_use.*' => __('tool'),
            'turns.*.must_not_use.*' => __('tool'),
            'turns.*.says_one_of.*.*' => __('word'),
            'turns.*.never_says.*' => __('word'),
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

                foreach ($this->input('turns') as $turn) {
                    if (filled($turn['judge_rule'] ?? null) || $turn['must_use'] !== [] || $turn['must_not_use'] !== [] || $turn['says_one_of'] !== [] || $turn['never_says'] !== []) {
                        return;
                    }
                }

                $validator->errors()->add('form', __('Add at least one check, so the case can pass or fail. "A good reply…" is enough.'));
            },
        ];
    }

    /**
     * @return TestCaseInput
     */
    public function testCase(): array
    {
        $maxQuoteRooms = $this->validated('max_quote_rooms');

        return [
            'name' => $this->string('name')->toString(),
            'group_name' => $this->string('group_name')->toString(),
            'place' => AiPlace::from($this->validated('place')),
            'teen_age_group' => $this->boolean('teen_age_group'),
            'max_quote_rooms' => $maxQuoteRooms === null ? null : (int) $maxQuoteRooms,
            'turns' => array_values($this->validated('turns')),
        ];
    }
}
