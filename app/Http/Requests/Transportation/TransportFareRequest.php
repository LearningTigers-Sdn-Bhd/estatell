<?php

namespace App\Http\Requests\Transportation;

use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Http\Requests\Catalogues\ChargeItemRequest;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Services\Transportation\TransportFares;
use Illuminate\Validation\Rule;

/**
 * Validates a fare. The charge item rules apply, with the fare's category set here (Transport) and its unit one of
 * the two a fare can have: per guest or once per trip.
 * A create takes the code and no `active`, as a new fare starts available. An update takes the code from the fare
 * Sheet and `active` from the Available switch; each is kept when not sent.
 */
class TransportFareRequest extends ChargeItemRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $fare = $this->route('chargeItem');

        $this->merge([
            'category' => TransactionCategory::Transport->value,
            // The Available switch sends no unit, so the fare keeps its own.
            'charging_unit' => $this->input('charging_unit', $fare instanceof ChargeItem ? $fare->charging_unit->value : null),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = $this->allRules();

        if ($this->isMethod('POST')) {
            unset($rules['active']);
        } else {
            $property = $this->route('property');
            $fare = $this->route('chargeItem');

            if ($property instanceof Property && $fare instanceof ChargeItem) {
                $rules['code'] = ['sometimes', ...self::codeRules($property, $fare->transaction_code_id)];
            }
            // Only the Available switch sends it. Without it the fare keeps its state. UpdateTransportFare guards turning off a
            // fare in use under a row lock, and refuses with a toast.
            $rules['active'] = ['sometimes', 'boolean'];
        }

        $rules['charging_unit'] = ['required', Rule::enum(ChargingUnit::class)->only(TransportFares::UNITS)];
        $rules['default_amount'] = ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'];

        return $rules;
    }
}
