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
                    foreach ($renderer->bodyErrors((string) $value, $kind) as $error) {
                        $fail($error);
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
