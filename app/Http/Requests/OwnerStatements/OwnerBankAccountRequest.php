<?php

namespace App\Http\Requests\OwnerStatements;

use Illuminate\Foundation\Http\FormRequest;

class OwnerBankAccountRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:120'],
            'account_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:34', 'regex:/^[0-9A-Za-z -]+$/'],
            'swift_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{8}([A-Za-z0-9]{3})?$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'bank_name.required' => __('Enter the bank name.'),
            'account_name.required' => __('Enter the account holder name.'),
            'account_number.required' => __('Enter the account number.'),
            'account_number.regex' => __('Use letters, numbers, spaces and dashes only.'),
            'swift_code.regex' => __('A SWIFT code is 8 or 11 letters and numbers.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['swift_code' => $this->filled('swift_code') ? strtoupper(trim((string) $this->input('swift_code'))) : null]);
    }

    /** @return array{bank_name: string, account_name: string, account_number: string, swift_code: string|null} */
    public function bank(): array
    {
        return [
            'bank_name' => $this->string('bank_name')->toString(),
            'account_name' => $this->string('account_name')->toString(),
            'account_number' => $this->string('account_number')->toString(),
            'swift_code' => $this->filled('swift_code') ? $this->string('swift_code')->toString() : null,
        ];
    }
}
