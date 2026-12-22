<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The OTA login whose contracts the admin wants to see. An empty login is answered by ChannelContractLoader. The
 * `can:admin` route middleware authorizes this request.
 */
class ReadChannelContractsRequest extends FormRequest
{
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
            'settings' => ['required', 'array'],
            'settings.user' => ['nullable', 'string', 'max:255'],
            'settings.password' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function username(): string
    {
        return (string) $this->validated('settings.user');
    }

    public function password(): string
    {
        return (string) $this->validated('settings.password');
    }
}
