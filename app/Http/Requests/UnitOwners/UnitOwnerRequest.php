<?php

namespace App\Http\Requests\UnitOwners;

use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Inertia\Inertia;

class UnitOwnerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('login_email');

        if (is_string($email)) {
            $email = trim($email);
            $this->merge(['login_email' => $email === '' ? null : mb_strtolower($email)]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:500'],
            'login_email' => ['nullable', 'email', 'max:255'],
        ];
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
