<?php

namespace App\Http\Requests\Reservations;

use App\Enums\Locale;
use App\Enums\TermsDocumentKind;
use App\Services\Registration\TermsRenderer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReservationConfirmationLetterRequest extends FormRequest
{
    /** The route middleware authorizes this request: `reservations.manage`. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The text follows the rules of a published letter: the letter placeholders only, no tick boxes, and
     * `{{booking_details}}` once at most on a line of its own.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'locale' => ['required', Rule::enum(Locale::class)],
            'body' => [
                'required', 'string', 'max:30000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    foreach (app(TermsRenderer::class)->bodyErrors((string) $value, TermsDocumentKind::ConfirmationLetter) as $error) {
                        $fail($error);
                    }
                },
            ],
            'show_prices' => ['required', 'boolean'],
            'show_payment_details' => ['required', 'boolean'],
        ];
    }

    public function locale(): Locale
    {
        return Locale::from($this->validated('locale'));
    }
}
