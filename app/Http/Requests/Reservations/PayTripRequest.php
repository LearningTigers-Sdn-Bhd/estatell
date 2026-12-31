<?php

namespace App\Http\Requests\Reservations;

use App\Data\Packages\PayTripData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pay the trip: a method of this lodge, an amount above 0 with at most two decimals, the reference, the day the money came in, notes and the
 * form's idempotency UUID. `PayTrip` checks the method at every lodge.
 */
class PayTripRequest extends FormRequest
{
    /**
     * The `can:payment.record` route middleware authorizes this request.
     */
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
            'payment_method_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999'],
            'reference' => ['nullable', 'string', 'max:100'],
            'received_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    public function toData(): PayTripData
    {
        return new PayTripData(
            paymentMethodId: $this->integer('payment_method_id'),
            amount: (string) $this->input('amount'),
            reference: filled($this->input('reference')) ? trim((string) $this->input('reference')) : null,
            idempotencyKey: (string) $this->input('idempotency_key'),
            notes: filled($this->input('notes')) ? trim((string) $this->input('notes')) : null,
            receivedOn: filled($this->input('received_on')) ? (string) $this->input('received_on') : null,
        );
    }
}
