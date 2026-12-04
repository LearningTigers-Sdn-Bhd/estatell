<?php

namespace App\Http\Requests\OwnerStatements;

use App\Enums\OwnerPaymentMethod;
use App\Enums\OwnerPaymentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OwnerPaymentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $paid = in_array($this->input('status'), [OwnerPaymentStatus::Paid->value, OwnerPaymentStatus::Partial->value], true);

        return [
            'status' => ['required', Rule::enum(OwnerPaymentStatus::class)->except(OwnerPaymentStatus::Reported)],
            'amount' => [$paid ? 'required' : 'nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'paid_on' => [$paid ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['nullable', Rule::enum(OwnerPaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => [$this->input('status') === OwnerPaymentStatus::OnHold->value ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => __('Enter the amount.'),
            'amount.regex' => __('Enter an amount like 1250.00.'),
            'paid_on.required' => __('Pick the date.'),
            'paid_on.date_format' => __('Pick the date.'),
            'paid_on.before_or_equal' => __('The date cannot be in the future.'),
            'note.required' => __('Say why the payment is on hold.'),
        ];
    }

    /** @return array{status: string, amount: string|null, paid_on: string|null, method: string|null, reference: string|null, note: string|null} */
    public function payment(): array
    {
        $optional = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->toString() : null;

        return [
            'status' => $this->string('status')->toString(),
            'amount' => $optional('amount'),
            'paid_on' => $optional('paid_on'),
            'method' => $optional('method'),
            'reference' => $optional('reference'),
            'note' => $optional('note'),
        ];
    }
}
