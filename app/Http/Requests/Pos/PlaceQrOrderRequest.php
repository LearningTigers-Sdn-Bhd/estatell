<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A guest's cart: the variants, quantities, chosen modifiers and combo selections. Price, stock and availability are
 * checked by the Action.
 */
class PlaceQrOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.variant_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'lines.*.note' => ['nullable', 'string', 'max:200'],
            'lines.*.modifier_option_ids' => ['nullable', 'array', 'max:30'],
            'lines.*.modifier_option_ids.*' => ['integer'],
            'lines.*.combo_selections' => ['nullable', 'array', 'max:20'],
            'lines.*.combo_selections.*' => ['array', 'max:20'],
            'lines.*.combo_selections.*.*' => ['integer'],
        ];
    }

    /**
     * @return list<array{variant_id: int, quantity: int, note: ?string, modifier_option_ids: list<int>, combo_selections: array<int, list<int>>}>
     */
    public function cartLines(): array
    {
        return array_values(array_map(function (array $line): array {
            $rawCombos = is_array($line['combo_selections'] ?? null) ? $line['combo_selections'] : [];
            $comboSelections = [];

            foreach ($rawCombos as $slotId => $variantIds) {
                $comboSelections[(int) $slotId] = array_values(array_map(intval(...), (array) $variantIds));
            }

            return [
                'variant_id' => (int) $line['variant_id'],
                'quantity' => (int) $line['quantity'],
                'note' => isset($line['note']) && trim((string) $line['note']) !== '' ? trim((string) $line['note']) : null,
                'modifier_option_ids' => array_values(array_map(intval(...), (array) ($line['modifier_option_ids'] ?? []))),
                'combo_selections' => $comboSelections,
            ];
        }, $this->validated('lines')));
    }
}
