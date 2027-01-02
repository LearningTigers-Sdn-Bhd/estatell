<?php

namespace App\Http\Requests\Rates;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The unsaved prices of the Pricing tab with their parts. Staff are still typing, so an amount that is not a price is empty. */
class PricePartsPreviewRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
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
            'rows' => ['present', 'array', 'max:200'],
            'rows.*.amount' => ['nullable'],
            'rows.*.parts' => ['present', 'array', 'max:10'],
            'rows.*.parts.*.charge_item_id' => ['nullable', 'integer'],
            'rows.*.parts.*.amount' => ['nullable'],
        ];
    }

    /**
     * @return list<array{amount: string|null, parts: list<array{charge_item_id: int|null, amount: string|null}>}>
     */
    public function rows(): array
    {
        return array_map(fn (array $row): array => [
            'amount' => $this->price($row['amount'] ?? null),
            'parts' => array_map(fn (array $part): array => [
                'charge_item_id' => isset($part['charge_item_id']) ? (int) $part['charge_item_id'] : null,
                'amount' => $this->price($part['amount'] ?? null),
            ], array_values($row['parts'])),
        ], array_values($this->validated('rows')));
    }

    private function price(mixed $value): ?string
    {
        return is_scalar($value) && preg_match('/^\d{1,10}(\.\d{1,2})?$/', (string) $value) === 1 ? (string) $value : null;
    }
}
