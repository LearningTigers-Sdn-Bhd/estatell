<?php

namespace App\Http\Requests\UnitOwners;

use Illuminate\Foundation\Http\FormRequest;

class OwnerReportPaymentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => __('Enter the amount you paid.'),
            'amount.regex' => __('Enter an amount like 21.00.'),
            'paid_on.required' => __('Pick the date you paid.'),
            'paid_on.date_format' => __('Pick the date you paid.'),
            'paid_on.before_or_equal' => __('The date cannot be in the future.'),
        ];
    }

    /** @return array{amount: string, paid_on: string, reference: string|null} */
    public function report(): array
    {
        return [
            'amount' => $this->string('amount')->toString(),
            'paid_on' => $this->string('paid_on')->toString(),
            'reference' => $this->filled('reference') ? $this->string('reference')->toString() : null,
        ];
    }
}
