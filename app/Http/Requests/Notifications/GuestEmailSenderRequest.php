<?php

namespace App\Http\Requests\Notifications;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Who the property's guest emails come from and where replies go. Both are optional: empty means the default. The
 * reply-to is never refused for a likely typo; the form only shows a quiet hint. See docs/38-guest-emails/06-sending.md.
 */
class GuestEmailSenderRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
     */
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
            'sender_name' => ['nullable', 'string', 'max:70', 'not_regex:/[<>@]/'],
            'reply_to' => ['nullable', 'string', 'email', 'max:254'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sender_name.not_regex' => __('The sender name cannot contain <, > or @.'),
        ];
    }
}
