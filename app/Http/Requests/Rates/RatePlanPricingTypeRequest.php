<?php

namespace App\Http\Requests\Rates;

use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Models\RatePlan;
use App\Services\Rates\PricingBasisLock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RatePlanPricingTypeRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A new package needs its nights. A plan that is already a package keeps them; they change on the Details form.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pricing_basis' => ['required', Rule::enum(PricingBasis::class)->only(PricingBasisLock::CHANGEABLE)],
            'package_unit' => ['exclude_unless:pricing_basis,package', 'required', Rule::enum(PackageUnit::class)],
            'fixed_nights' => [
                'exclude_unless:pricing_basis,package',
                Rule::excludeIf($this->ratePlan()->pricing_basis === PricingBasis::Package),
                'required', 'integer', 'between:1,30',
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $lock = app(PricingBasisLock::class);
                $locked = $lock->message($this->ratePlan());

                if ($locked !== null) {
                    $validator->errors()->add('form', $locked);

                    return;
                }

                $refusal = $lock->roomTypeMessage($this->ratePlan(), $this->pricingBasis());

                if ($refusal !== null) {
                    $validator->errors()->add('pricing_basis', $refusal);
                }
            },
        ];
    }

    public function pricingBasis(): PricingBasis
    {
        return PricingBasis::from($this->string('pricing_basis')->value());
    }

    public function packageUnit(): ?PackageUnit
    {
        return $this->safe()->has('package_unit') ? PackageUnit::from($this->string('package_unit')->value()) : null;
    }

    public function fixedNights(): ?int
    {
        return $this->safe()->has('fixed_nights') ? $this->integer('fixed_nights') : null;
    }

    private function ratePlan(): RatePlan
    {
        /** @var RatePlan */
        return $this->route('ratePlan');
    }
}
