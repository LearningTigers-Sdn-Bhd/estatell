<?php

namespace App\Http\Requests\Payments;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class QuoteRefundRequest extends FormRequest
{
    /**
     * The `can:payment.refund` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the shape is checked here. An invalid amount answers with the quote's refusal message. No method means each
     * share's own method.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_method_id' => ['nullable', 'integer'],
            'amount' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function methodId(): ?int
    {
        return $this->filled('payment_method_id') ? $this->integer('payment_method_id') : null;
    }
}
