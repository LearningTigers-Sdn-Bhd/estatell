<?php

namespace App\Http\Requests\Reservations;

use App\Actions\Transportation\SetTransportLeg;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\Reservation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Set transport for several rooms (the reservation's Set transport Dialog, and the portal's boats). Each unit row may send
 * `in` and `out` (boat legs) and `transfer_in` and `transfer_out` (road legs). See docs/24-transportation/01-overview.md#not-built-yet.
 */
class TransportLegsRequest extends FormRequest
{
    /** The request key of each mode and direction. */
    private const KEYS = ['in' => 'boat.in', 'out' => 'boat.out', 'transfer_in' => 'road.in', 'transfer_out' => 'road.out'];

    /**
     * The `can:reservations.manage` and `transportation` route middleware authorize this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each unit must belong to this reservation and this property, so a unit of another booking is a 422 and nothing is
     * saved. Only the shape of each leg is checked here; `SetTransportLegs` checks the rest.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        $rules = [
            'units' => ['required', 'array', 'min:1'],
            'units.*.unit_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('reservation_units', 'id')
                    ->where('reservation_id', $this->reservationId())
                    ->where('property_id', $property->id),
            ],
        ];

        foreach (['in', 'out'] as $key) {
            $rules += [
                "units.*.{$key}" => ['sometimes', 'nullable', 'array'],
                "units.*.{$key}.mode" => ["required_with:units.*.{$key}", Rule::enum(TransportChargeType::class)],
                "units.*.{$key}.boat_departure_id" => ["required_if:units.*.{$key}.mode,".TransportChargeType::PerPerson->value, 'nullable', 'integer'],
                "units.*.{$key}.transport_route_id" => ['nullable', 'integer'],
                "units.*.{$key}.time" => ['nullable', 'date_format:H:i'],
                "units.*.{$key}.note" => ['nullable', 'string', 'max:255'],
            ];
        }

        foreach (['transfer_in', 'transfer_out'] as $key) {
            $rules += [
                "units.*.{$key}" => ['sometimes', 'nullable', 'array'],
                "units.*.{$key}.mode" => ["required_with:units.*.{$key}", Rule::enum(TransportChargeType::class)],
                "units.*.{$key}.transfer_route_id" => ["required_with:units.*.{$key}", 'integer'],
                "units.*.{$key}.pickup_time" => ["required_with:units.*.{$key}", 'date_format:H:i'],
                "units.*.{$key}.flight_number" => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'],
                "units.*.{$key}.bags" => ['nullable', 'integer', 'min:0', 'max:99'],
                "units.*.{$key}.note" => ['nullable', 'string', 'max:200'],
            ];
        }

        return $rules;
    }

    protected function reservationId(): int
    {
        $reservation = $this->route('reservation');

        if (! $reservation instanceof Reservation) {
            throw new LogicException('The reservation route binding is missing.');
        }

        return $reservation->id;
    }

    /**
     * The changes keyed by unit id, then by mode and direction (`boat.in`). A leg is in the array only when the request
     * sent it: a leg sets it, null clears it, and an absent key is left alone. A road leg sets part 1 and keeps the other
     * parts; "No transfer" clears every part, so the transfer is gone, not shortened.
     *
     * @return array<int, array<string, TransportLegData|null>>
     */
    public function changes(): array
    {
        $changes = [];

        foreach ($this->validated('units') as $row) {
            $change = [];

            foreach (self::KEYS as $key => $legKey) {
                if (! array_key_exists($key, $row)) {
                    continue;
                }

                [$mode, $direction] = [TransportMode::from(strtok($legKey, '.')), TransportDirection::from(substr($legKey, 5))];
                $leg = $row[$key];

                $change[$legKey] = match (true) {
                    ! is_array($leg) => null,
                    $mode === TransportMode::Boat => TransportLegData::fromBoatInput($leg, $direction),
                    default => TransportLegData::fromRoadInput($leg, $direction),
                };

                if ($mode === TransportMode::Road && $change[$legKey] === null) {
                    foreach (range(2, SetTransportLeg::MAX_PARTS) as $part) {
                        $change["{$legKey}.{$part}"] = null;
                    }
                }
            }

            $changes[(int) $row['unit_id']] = $change;
        }

        return $changes;
    }
}
