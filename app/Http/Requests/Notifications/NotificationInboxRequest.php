<?php

namespace App\Http\Requests\Notifications;

use App\Enums\NotificationInboxTab;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Which rows of the in-app sheet a request is about: the tab, whether "Show all" is on, and for the list the page.
 */
class NotificationInboxRequest extends FormRequest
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
            'tab' => ['sometimes', Rule::enum(NotificationInboxTab::class)],
            'show_hidden' => ['sometimes', 'boolean'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function tab(): NotificationInboxTab
    {
        return $this->enum('tab', NotificationInboxTab::class) ?? NotificationInboxTab::All;
    }

    public function showHidden(): bool
    {
        return $this->boolean('show_hidden');
    }

    public function cursor(): ?string
    {
        $cursor = $this->validated('cursor');

        return is_string($cursor) ? $cursor : null;
    }
}
