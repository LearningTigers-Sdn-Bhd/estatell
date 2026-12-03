<?php

namespace App\Http\Requests\Notifications;

use App\Enums\NotificationFeature;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHiddenNotificationFeaturesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'hidden' => ['present', 'array'],
            'hidden.*' => ['required', Rule::enum(NotificationFeature::class)],
        ];
    }

    /**
     * @return list<NotificationFeature>
     */
    public function hidden(): array
    {
        /** @var list<string> $values */
        $values = $this->validated('hidden', []);

        return array_map(fn (string $value): NotificationFeature => NotificationFeature::from($value), $values);
    }
}
