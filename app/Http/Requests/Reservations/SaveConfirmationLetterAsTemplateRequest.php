<?php

namespace App\Http\Requests\Reservations;

use App\Enums\Locale;
use App\Enums\TermsDocumentKind;
use App\Models\Property;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveConfirmationLetterAsTemplateRequest extends FormRequest
{
    /** The route middleware authorizes this request: `reservations.manage` and `settings.manage`. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'locale' => ['required', Rule::enum(Locale::class)],
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $taken = $property->termsDocuments()
                        ->ofKind(TermsDocumentKind::ConfirmationLetter)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->exists();

                    if ($taken) {
                        $fail(__('Another letter already uses this name.'));
                    }
                },
            ],
        ];
    }

    public function locale(): Locale
    {
        return Locale::from($this->validated('locale'));
    }
}
