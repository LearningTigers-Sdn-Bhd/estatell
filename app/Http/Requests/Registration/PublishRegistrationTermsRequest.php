<?php

namespace App\Http\Requests\Registration;

use App\Enums\Locale;
use App\Models\TermsDocument;
use App\Services\Registration\TermsRenderer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublishRegistrationTermsRequest extends FormRequest
{
    private const MAX_CHECKLIST_ITEMS = 10;

    /** The route middleware authorizes this request: `registration-card.manage-terms` for terms, `settings.manage` for letters. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $renderer = app(TermsRenderer::class);
        $kind = $this->termsDocument()->kind;

        return [
            'locale' => ['required', Rule::enum(Locale::class)],
            'body' => [
                'required', 'string', 'max:30000',
                function (string $attribute, mixed $value, Closure $fail) use ($renderer, $kind): void {
                    $unknown = $renderer->unknownPlaceholders((string) $value, $kind);

                    if ($unknown !== []) {
                        $fail(__('Unknown placeholder: :names.', ['names' => implode(', ', array_map(fn (string $name): string => '{{'.$name.'}}', $unknown))]));
                    }

                    if (! $kind->allowsChecklistItems() && $renderer->items((string) $value) !== []) {
                        $fail(__('A letter has no tick boxes. Remove the lines that start with "- [ ]".'));
                    }

                    if (! $renderer->placesBookingDetailsOnce((string) $value)) {
                        $fail(__('Put {{booking_details}} on a line of its own, once at most.'));
                    }

                    if (count($renderer->items((string) $value)) > self::MAX_CHECKLIST_ITEMS) {
                        $fail(__('A version can have at most :max checklist items.', ['max' => self::MAX_CHECKLIST_ITEMS]));
                    }
                },
            ],
        ];
    }

    public function locale(): Locale
    {
        return Locale::from($this->validated('locale'));
    }

    private function termsDocument(): TermsDocument
    {
        /** @var TermsDocument $document */
        $document = $this->route('termsDocument');

        return $document;
    }
}
