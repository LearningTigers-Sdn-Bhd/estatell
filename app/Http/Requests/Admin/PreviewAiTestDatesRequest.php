<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One text of the case page while it is typed, to show its dates. The `can:admin` route middleware authorizes it.
 */
class PreviewAiTestDatesRequest extends FormRequest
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
        return ['text' => ['required', 'string', 'max:2000']];
    }
}
