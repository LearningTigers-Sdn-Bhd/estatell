<?php

namespace App\Http\Requests\Admin;

use App\Enums\AiPlace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One guest message of a test chat. Without `chat` a new chat starts. The `can:admin` route middleware authorizes it.
 */
class SendAiTestMessageRequest extends FormRequest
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
            'place' => ['required', Rule::enum(AiPlace::class)->only(AiPlace::templatePlaces())],
            'text' => ['required', 'string', 'max:2000'],
            'chat' => ['nullable', 'uuid'],
        ];
    }

    public function place(): AiPlace
    {
        return AiPlace::from($this->validated('place'));
    }
}
