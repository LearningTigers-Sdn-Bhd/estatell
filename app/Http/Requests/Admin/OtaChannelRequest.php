<?php

namespace App\Http\Requests\Admin;

use App\Models\OtaChannel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a channel or edit its name and logo. The route's `channel` parameter, when present, is left out of the unique check, so a
 * channel keeps its own name. The `can:admin` route middleware authorizes this request.
 */
class OtaChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:80',
                'regex:/[A-Za-z0-9]/',
                Rule::unique('ota_channels', 'name')->ignore($this->route('channel')),
            ],
            'logo' => ['nullable', 'file', 'mimetypes:'.implode(',', OtaChannel::LOGO_MIME_TYPES), 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
            'remove_logo' => $this->route('channel') === null ? ['exclude'] : ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => __('Use at least one letter or number.'),
            'name.unique' => __('A channel with this name already exists.'),
            'logo.mimetypes' => __('The logo must be a PNG or JPEG image.'),
        ];
    }
}
