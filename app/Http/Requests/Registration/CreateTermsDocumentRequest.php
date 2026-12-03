<?php

namespace App\Http\Requests\Registration;

use App\Enums\TermsDocumentKind;
use App\Enums\TermsPreset;
use App\Models\Property;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateTermsDocumentRequest extends FormRequest
{
    /** The route middleware authorizes this request: `registration-card.manage-terms` for terms, `settings.manage` for letters. */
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
            'preset' => ['required', Rule::enum(TermsPreset::class)],
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $taken = $property->termsDocuments()
                        ->ofKind($this->kind())
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->exists();

                    if ($taken) {
                        $fail($this->kind() === TermsDocumentKind::ConfirmationLetter
                            ? __('Another letter already uses this name.')
                            : __('Another terms document already uses this name.'));
                    }
                },
            ],
        ];
    }

    /** The kind of document to create, from the settings page the request came from. */
    public function kind(): TermsDocumentKind
    {
        return $this->routeIs('settings.confirmation-letter.*')
            ? TermsDocumentKind::ConfirmationLetter
            : TermsDocumentKind::RegistrationTerms;
    }

    public function preset(): TermsPreset
    {
        return TermsPreset::from($this->validated('preset'));
    }
}
