<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Which test cases to run: one case, one group, the failed ones, or all when nothing is sent. The `can:admin` route
 * middleware authorizes it.
 */
class StartAiTestRunRequest extends FormRequest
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
            'case' => ['nullable', 'integer'],
            'group' => ['nullable', 'string', 'max:255'],
            'failed' => ['nullable', 'boolean'],
        ];
    }

    public function caseId(): ?int
    {
        return $this->filled('case') ? $this->integer('case') : null;
    }

    public function group(): ?string
    {
        return $this->filled('group') ? $this->string('group')->toString() : null;
    }
}
