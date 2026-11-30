<?php

namespace App\Http\Requests\Transfers;

use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportVehicle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Add or change a vehicle on the Transfers settings Vehicles tab. */
class TransferVehicleRequest extends FormRequest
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
        $vehicle = $this->route('transferVehicle');

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'plate' => filled($this->input('plate')) ? trim((string) $this->input('plate')) : null,
            'seats' => filled($this->input('seats')) ? $this->input('seats') : null,
            'active' => $this->boolean('active', $vehicle instanceof TransportVehicle ? $vehicle->active : true),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        $vehicle = $this->route('transferVehicle');
        $vehicleId = $vehicle instanceof TransportVehicle ? $vehicle->id : null;

        return [
            'name' => [
                'required', 'string', 'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $vehicleId): void {
                    $taken = TransportVehicle::query()->ofMode(TransportMode::Road)
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($vehicleId !== null, fn ($query) => $query->whereKeyNot($vehicleId))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another vehicle already uses this name.'));
                    }
                },
            ],
            'plate' => ['nullable', 'string', 'max:20'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:999'],
            'active' => ['boolean'],
        ];
    }

    /**
     * The form's `plate` is stored as the vehicle's `registration`.
     *
     * @return array{name: string, registration: ?string, seats: ?int, active: bool}
     */
    public function vehicleAttributes(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'registration' => $this->validated('plate'),
            'seats' => $this->validated('seats') === null ? null : (int) $this->validated('seats'),
            'active' => (bool) $this->validated('active'),
        ];
    }
}
