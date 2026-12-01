<?php

namespace App\Http\Requests\Transportation;

use App\Models\Property;
use App\Models\TransportCrewMember;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Add or change a person on Settings › Transportation › Crew. An empty `works_for` means own staff. The phone is stored
 * as E.164; a number with no country code is read as one of the property's country.
 */
class TransportCrewMemberRequest extends FormRequest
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
        $crewMember = $this->route('crewMember');

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'phone' => filled($this->input('phone')) ? trim((string) $this->input('phone')) : null,
            'works_for' => filled($this->input('works_for')) ? trim((string) $this->input('works_for')) : null,
            'active' => $this->boolean('active', $crewMember instanceof TransportCrewMember ? $crewMember->active : true),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        $crewMember = $this->route('crewMember');
        $crewMemberId = $crewMember instanceof TransportCrewMember ? $crewMember->id : null;

        return [
            'name' => [
                'required', 'string', 'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $crewMemberId): void {
                    $taken = TransportCrewMember::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($crewMemberId !== null, fn ($query) => $query->whereKeyNot($crewMemberId))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another crew member already uses this name.'));
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'max:30', (new Phone)->country($this->phoneRegion())->international()],
            'works_for' => ['nullable', 'string', 'max:60'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array{name: string, phone: ?string, works_for: ?string, active: bool}
     */
    public function crewMemberAttributes(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'phone' => filled($this->validated('phone')) ? (new PhoneNumber((string) $this->validated('phone'), $this->phoneRegion()))->formatE164() : null,
            'works_for' => $this->validated('works_for'),
            'active' => (bool) $this->validated('active'),
        ];
    }

    /** A number typed without a country code is read as a number of the property's country. */
    private function phoneRegion(): string
    {
        /** @var Property $property */
        $property = $this->route('property');

        return $property->country_code ?? 'MY';
    }
}
