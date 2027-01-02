<?php

namespace App\Http\Requests\ExtraBeds;

use App\Models\ChargeItem;
use App\Models\ExtraBed;
use App\Models\Property;
use App\Models\Tax;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add or save a type of extra bed. */
class ExtraBedRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'default_amount' => is_numeric($this->input('default_amount')) && (float) $this->input('default_amount') === 0.0 ? null : $this->input('default_amount'),
        ]);
    }

    /**
     * The name must be free among the charge items, because the type's own charge item takes it.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        $extraBed = $this->route('extraBed');
        $ownChargeItemId = $extraBed instanceof ExtraBed ? $extraBed->charge_item_id : null;

        return [
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $ownChargeItemId): void {
                    $taken = ChargeItem::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($ownChargeItemId !== null, fn ($query) => $query->whereKeyNot($ownChargeItemId))
                        ->with('extraBed')
                        ->first();

                    if ($taken !== null) {
                        $fail($taken->extraBed !== null
                            ? __('Another type already uses this name.')
                            : __('A charge item already uses this name. Rename it in Charge items first, or choose another name.'));
                    }
                },
            ],
            'quantity' => ['required', 'integer', 'min:0', 'max:9999'],
            'default_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'active' => ['required', 'boolean'],
            'tax_ids' => ['present', 'array'],
            'tax_ids.*' => ['integer', 'distinct', Rule::exists(Tax::class, 'id')->where('property_id', $property->id)],
        ];
    }

    /**
     * @return array{name: string, quantity: int, default_amount: ?string, active: bool, tax_ids: list<int>}
     */
    public function extraBedAttributes(): array
    {
        $amount = $this->validated('default_amount');

        return [
            'name' => (string) $this->validated('name'),
            'quantity' => (int) $this->validated('quantity'),
            'default_amount' => $amount === null ? null : (string) $amount,
            'active' => (bool) $this->validated('active'),
            'tax_ids' => array_values(array_map(intval(...), (array) $this->validated('tax_ids', []))),
        ];
    }
}
