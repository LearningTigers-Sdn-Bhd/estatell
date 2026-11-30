<?php

namespace App\Http\Requests\Transportation;

use App\Enums\ChargingUnit;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\TransportRoute;
use App\Services\Transportation\TransportFares;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or change a route on Settings › Transportation › Routes. A new route takes one of the property's modes; a property
 * with one mode needs no `mode`. An edit keeps the route's mode and direction, whatever is sent. A boat route has no
 * private price until step 11: the charter price still comes from the Fares tab. The per person price is a per guest
 * fare and the private price a once per trip fare; a route keeps an item it already has that is not a fare.
 */
class TransportRouteRequest extends FormRequest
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
        $route = $this->route('transportRoute');
        $modes = Transportation::modes($this->property());

        // A route of a mode the property no longer uses is hidden from the list, so it cannot be changed either.
        abort_if($route instanceof TransportRoute && ! in_array($route->mode, $modes, true), 404);

        $mode = match (true) {
            $route instanceof TransportRoute => $route->mode->value,
            filled($this->input('mode')) => (string) $this->input('mode'),
            count($modes) === 1 => $modes[0]->value,
            default => null,
        };
        $optional = fn (string $key): mixed => filled($this->input($key)) ? $this->input($key) : null;

        $this->merge([
            'mode' => $mode,
            'name' => trim((string) $this->input('name')),
            'place' => trim((string) $this->input('place')),
            'minutes' => $optional('minutes'),
            'seats' => $optional('seats'),
            'per_person_charge_item_id' => $optional('per_person_charge_item_id'),
            'private_charge_item_id' => $mode === TransportMode::Boat->value ? null : $optional('private_charge_item_id'),
            'default_vehicle_id' => $optional('default_vehicle_id'),
            // The Sheet has no Available switch, so an edit that sends none keeps the route's own state.
            'active' => $this->boolean('active', $route instanceof TransportRoute ? $route->active : true),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();
        $route = $this->route('transportRoute');
        $routeId = $route instanceof TransportRoute ? $route->id : null;
        $modes = array_map(fn (TransportMode $mode): string => $mode->value, Transportation::modes($property));
        $fare = fn (ChargingUnit $unit): Closure => function (string $attribute, mixed $value, Closure $fail) use ($property, $route, $unit): void {
            if ($route instanceof TransportRoute && (int) $value === $route->getAttribute($attribute)) {
                return;
            }

            $chargeItem = ChargeItem::query()->where('property_id', $property->id)->with('transactionCode')->find((int) $value);

            if ($chargeItem === null || ! app(TransportFares::class)->fits($chargeItem, $unit)) {
                $fail($unit === ChargingUnit::PerGuest
                    ? __('Pick an available fare charged per guest.')
                    : __('Pick an available fare charged once per trip.'));
            }
        };

        return [
            'mode' => ['required', Rule::in($modes)],
            'name' => [
                'required', 'string', 'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $routeId): void {
                    $mode = TransportMode::tryFrom((string) $this->input('mode'));

                    if ($mode === null) {
                        return;
                    }

                    $taken = TransportRoute::query()->ofMode($mode)
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($routeId !== null, fn ($query) => $query->whereKeyNot($routeId))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another route already uses this name.'));
                    }
                },
            ],
            'place' => ['required', 'string', 'max:120'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'per_person_charge_item_id' => ['nullable', 'integer', $fare(ChargingUnit::PerGuest)],
            'private_charge_item_id' => ['nullable', 'integer', $fare(ChargingUnit::PerItem)],
            'default_vehicle_id' => [
                'nullable', 'integer',
                Rule::exists('transport_vehicles', 'id')->where('property_id', $property->id)->where('mode', $this->input('mode'))->where('active', true),
            ],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array{mode: string, name: string, place: string, minutes: ?int, seats: ?int, per_person_charge_item_id: ?int, private_charge_item_id: ?int, default_vehicle_id: ?int, active: bool}
     */
    public function routeAttributes(): array
    {
        $optionalInt = fn (string $key): ?int => $this->validated($key) === null ? null : (int) $this->validated($key);

        return [
            'mode' => (string) $this->validated('mode'),
            'name' => (string) $this->validated('name'),
            'place' => (string) $this->validated('place'),
            'minutes' => $optionalInt('minutes'),
            'seats' => $optionalInt('seats'),
            'per_person_charge_item_id' => $optionalInt('per_person_charge_item_id'),
            'private_charge_item_id' => $optionalInt('private_charge_item_id'),
            'default_vehicle_id' => $optionalInt('default_vehicle_id'),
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
