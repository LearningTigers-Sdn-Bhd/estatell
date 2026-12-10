<?php

namespace App\Http\Requests\Notifications;

use App\Enums\GuestEmail;
use App\Services\Notifications\GuestEmailText;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A property's own subject and message for a guest email. Only the email's own placeholders are allowed, and the link
 * guard refuses short links and more than two links. See docs/38-guest-emails/02-emails.md#link-guard.
 */
class GuestEmailRequest extends FormRequest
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
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $email = $this->route('email');
            if (! $email instanceof GuestEmail || ! $email->isEditable()) {
                return;
            }

            $text = app(GuestEmailText::class);
            $subject = (string) $this->input('subject');
            $body = (string) $this->input('body');

            if ($text->hasShortLink($subject.' '.$body)) {
                $validator->errors()->add($text->hasShortLink($subject) ? 'subject' : 'body', __('Use the full link. Short links often send emails to spam.'));
            } elseif ($text->linkCount($subject.' '.$body) > GuestEmailText::MAX_LINKS) {
                $validator->errors()->add('body', __('Use at most 2 links. Booking links are added for you.'));
            }

            foreach (['subject', 'body'] as $field) {
                $unknown = $text->unknownPlaceholders($email, (string) $this->input($field));
                if ($unknown !== []) {
                    $validator->errors()->add($field, __('Unknown placeholder: :names. Use only the placeholders listed below.', [
                        'names' => implode(', ', array_map(fn (string $name): string => '{'.$name.'}', $unknown)),
                    ]));
                }
            }
        }];
    }
}
