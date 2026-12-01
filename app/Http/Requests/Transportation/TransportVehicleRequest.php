<?php

namespace App\Http\Requests\Transportation;

use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\TransportVehicle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or change a vehicle on Settings › Transportation › Vehicles. A new vehicle takes one of the property's modes; a
 * property with one mode needs no `mode`. An edit keeps the vehicle's mode, whatever is sent.
 */
class TransportVehicleRequest extends FormRequest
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
        $vehicle = $this->route('vehicle');
        $modes = Transportation::modes($this->property());

        // A vehicle of a mode the property no longer uses is hidden from the list, so it cannot be changed either.
        abort_if($vehicle instanceof TransportVehicle && ! in_array($vehicle->mode, $modes, true), 404);

        $this->merge([
            'mode' => match (true) {
                $vehicle instanceof TransportVehicle => $vehicle->mode->value,
                filled($this->input('mode')) => (string) $this->input('mode'),
                count($modes) === 1 => $modes[0]->value,
                default => null,
            },
            'name' => trim((string) $this->input('name')),
            'registration' => filled($this->input('registration')) ? trim((string) $this->input('registration')) : null,
            'seats' => filled($this->input('seats')) ? $this->input('seats') : null,
            // The Dialog has no Available switch, so an edit that sends none keeps the vehicle's own state.
            'active' => $this->boolean('active', $vehicle instanceof TransportVehicle ? $vehicle->active : true),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();
        $vehicle = $this->route('vehicle');
        $vehicleId = $vehicle instanceof TransportVehicle ? $vehicle->id : null;
        $modes = array_map(fn (TransportMode $mode): string => $mode->value, Transportation::modes($property));

        return [
            'mode' => ['required', Rule::in($modes)],
            'name' => [
                'required', 'string', 'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $vehicleId): void {
                    $mode = TransportMode::tryFrom((string) $this->input('mode'));

                    if ($mode === null) {
                        return;
                    }

                    $taken = TransportVehicle::query()->ofMode($mode)
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($vehicleId !== null, fn ($query) => $query->whereKeyNot($vehicleId))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another vehicle already uses this name.'));
                    }
                },
            ],
            'registration' => ['nullable', 'string', 'max:30'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array{mode: string, name: string, registration: ?string, seats: ?int, active: bool}
     */
    public function vehicleAttributes(): array
    {
        return [
            'mode' => (string) $this->validated('mode'),
            'name' => (string) $this->validated('name'),
            'registration' => $this->validated('registration'),
            'seats' => $this->validated('seats') === null ? null : (int) $this->validated('seats'),
            'active' => (bool) $this->validated('active'),
        ];
    }

    private function property(): Property
    {
        /** @var Property $property */
        $property = $this->route('property');

        return $property;
    }
}
