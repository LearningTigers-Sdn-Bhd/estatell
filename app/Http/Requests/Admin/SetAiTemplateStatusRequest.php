<?php

namespace App\Http\Requests\Admin;

use App\Enums\AiTemplateStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The `can:admin` route middleware authorizes this request.
 */
class SetAiTemplateStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(AiTemplateStatus::class)],
        ];
    }

    public function status(): AiTemplateStatus
    {
        return AiTemplateStatus::from($this->string('status')->toString());
    }
}
