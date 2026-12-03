<?php

namespace App\Http\Requests\Catalogues;

use App\Data\Catalogues\TaxInputData;
use App\Enums\TaxRateType;
use App\Models\Property;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Services\EInvoice\LhdnTaxType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

class TaxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $registrationNumber = filled($this->input('registration_number'))
            ? Str::of((string) $this->input('registration_number'))->trim()->upper()->replaceMatches('/\s+/', ' ')->toString()
            : null;

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => Str::of((string) $this->input('code'))->trim()->upper()->replaceMatches('/[^A-Z0-9]+/', '_')->trim('_')->toString(),
            'registration_number' => $registrationNumber,
        ]);
    }

    public function toTaxData(): TaxInputData
    {
        return new TaxInputData(
            name: $this->string('name')->toString(),
            code: $this->string('code')->toString(),
            rateType: TaxRateType::from($this->string('rate_type')->toString()),
            rate: $this->string('rate')->toString(),
            isInclusive: $this->boolean('is_inclusive'),
            foreignGuestsOnly: $this->boolean('foreign_guests_only'),
            collectAtCheckIn: $this->boolean('collect_at_check_in'),
            canBeWaived: $this->boolean('can_be_waived'),
            registrationNumber: $this->filled('registration_number') ? $this->string('registration_number')->toString() : null,
            enabled: $this->boolean('enabled'),
            lhdnTaxType: $this->filled('lhdn_tax_type') ? $this->string('lhdn_tax_type')->toString() : null,
            bedRate: $this->input('rate_type') === TaxRateType::Flat->value && $this->filled('bed_rate') ? $this->string('bed_rate')->toString() : null,
        );
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        $current = $this->route('tax');
        if (! $current instanceof Tax) {
            $current = null;
        }

        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueTaxValue($property, $current, 'name', __('Another tax already uses this name.'))],
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Z0-9]+(?:_[A-Z0-9]+)*$/',
                $this->uniqueTaxValue($property, $current, 'code', __('Another tax already uses this code.')),
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    if ($current instanceof Tax && $current->transactionCode()->whereNotNull('system_key')->exists()) {
                        return;
                    }

                    $query = TransactionCode::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(code) = ?', [mb_strtolower('TAX_'.(string) $value)])
                        ->when($current instanceof Tax, fn (Builder $builder) => $builder->whereKeyNot($current->transaction_code_id));

                    if ($query->exists()) {
                        $fail(__('The posting code TAX_:code is already in use.', ['code' => $value]));
                    }
                },
            ],
            'rate_type' => ['required', Rule::enum(TaxRateType::class)],
            'rate' => [
                'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->input('rate_type') === TaxRateType::Percent->value && (float) $value > 100) {
                        $fail(__('A percentage tax cannot exceed 100%.'));
                    }
                },
            ],
            'bed_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'is_inclusive' => ['required', 'boolean'],
            'foreign_guests_only' => ['required', 'boolean'],
            'collect_at_check_in' => ['required', 'boolean'],
            'can_be_waived' => ['required', 'boolean'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'enabled' => ['required', 'boolean'],
            'lhdn_tax_type' => ['nullable', Rule::in(array_column(LhdnTaxType::options(), 'value'))],
        ];
    }

    private function uniqueTaxValue(Property $property, ?Tax $current, string $column, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($property, $current, $column, $message): void {
            $expression = match ($column) {
                'name' => 'lower(name) = ?',
                'code' => 'lower(code) = ?',
                default => throw new LogicException('Unsupported unique tax column.'),
            };

            $taken = Tax::query()
                ->where('property_id', $property->id)
                ->whereRaw($expression, [mb_strtolower((string) $value)])
                ->when($current instanceof Tax, fn (Builder $query) => $query->whereKeyNot($current->id))
                ->exists();

            if ($taken) {
                $fail($message);
            }
        };
    }
}
