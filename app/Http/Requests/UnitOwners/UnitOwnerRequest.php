<?php

namespace App\Http\Requests\UnitOwners;

use App\Enums\Gender;
use App\Enums\UnitOwnerKind;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;

class UnitOwnerRequest extends FormRequest
{
    private const TEXT_FIELDS = ['name', 'identity_number', 'gender', 'phone', 'email', 'address', 'registration_number', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email', 'notes', 'login_email'];

    private const PERSON_FIELDS = ['identity_number', 'gender', 'phone'];

    private const COMPANY_FIELDS = ['registration_number', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email'];

    protected function prepareForValidation(): void
    {
        $values = [];

        foreach (self::TEXT_FIELDS as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($value);
                $values[$field] = $value === '' ? null : $value;
            }
        }

        foreach (['login_email', 'email', 'pic_email'] as $field) {
            if (is_string($values[$field] ?? null)) {
                $values[$field] = mb_strtolower($values[$field]);
            }
        }

        $this->merge($values);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $company = $this->input('kind') === UnitOwnerKind::Company->value;
        $required = fn (bool $needed): string => $needed ? 'required' : 'nullable';

        return [
            'kind' => ['required', Rule::enum(UnitOwnerKind::class)],
            'name' => ['required', 'string', 'max:120'],
            'identity_number' => [$required(! $company), 'string', 'max:30'],
            'gender' => [$required(! $company), Rule::enum(Gender::class)],
            'phone' => [$required(! $company), 'string', 'max:40'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'registration_number' => [$required($company), 'string', 'max:40'],
            'pic_name' => [$required($company), 'string', 'max:120'],
            'pic_identity_number' => [$required($company), 'string', 'max:30'],
            'pic_gender' => [$required($company), Rule::enum(Gender::class)],
            'pic_phone' => [$required($company), 'string', 'max:40'],
            'pic_email' => [$required($company), 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'login_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * The owner's details without the login email. A person has no company fields and a company has no personal ones,
     * so the fields of the other kind are cleared.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $details = $this->safe()->except('login_email');
        $other = $this->validated('kind') === UnitOwnerKind::Company->value ? self::PERSON_FIELDS : self::COMPANY_FIELDS;

        return [...$details, ...array_fill_keys($other, null)];
    }

    /** @return list<callable(Validator): void> */
    public function after(UnitOwnerLoginCheck $check): array
    {
        return [
            function (Validator $validator) use ($check): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Property $property */
                $property = $this->route('property');
                /** @var UnitOwner|null $unitOwner */
                $unitOwner = $this->route('unitOwner');

                $name = $this->validated('name');
                $email = $this->validated('login_email');

                $duplicateName = $property->unitOwners()->active()
                    ->whereRaw('lower(name) = lower(?)', [$name])
                    ->when($unitOwner !== null, fn ($query) => $query->where('id', '<>', $unitOwner?->id))
                    ->exists();

                if ($duplicateName) {
                    $validator->errors()->add('name', __('A unit owner with this name already exists.'));
                }

                $refusal = $check->refusal($property, $unitOwner, $email);

                if ($refusal !== null) {
                    $validator->errors()->add('login_email', $refusal->message());
                    Inertia::flash('toast', ['type' => 'error', 'message' => $refusal->message()]);
                }
            },
        ];
    }
}
