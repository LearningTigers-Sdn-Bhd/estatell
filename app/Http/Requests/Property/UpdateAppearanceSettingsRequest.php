<?php

namespace App\Http\Requests\Property;

use App\Enums\ThemePackage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppearanceSettingsRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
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
            'theme_package' => ['required', Rule::enum(ThemePackage::class)],
        ];
    }

    public function themePackage(): ThemePackage
    {
        return ThemePackage::from($this->validated('theme_package'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'theme_package.required' => __('Choose a theme.'),
            'theme_package.enum' => __('Choose a theme.'),
        ];
    }
}
