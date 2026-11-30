<?php

namespace App\Actions\Transportation;

use App\Models\Property;
use App\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveTransportVehicle
{
    /**
     * Add a boat or road vehicle to the property, or change one (`$vehicle`): its name, registration, seats and whether it
     * can be picked. The mode is set once, when it is added. A vehicle is never deleted, so the runs that used it keep their
     * name. Logs `transport_vehicle.created` or `transport_vehicle.updated`.
     * See docs/24-transportation/07-transportation.md#settings.
     *
     * @param  array{mode?: string, name: string, registration: ?string, seats: ?int, active: bool}  $attributes
     */
    public function __invoke(User $actor, Property $property, array $attributes, ?TransportVehicle $vehicle = null): TransportVehicle
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $vehicle): TransportVehicle {
            if ($vehicle !== null) {
                unset($attributes['mode']);
            }

            $vehicle ??= new TransportVehicle;
            $vehicle->fill($attributes);
            $vehicle->property_id = $property->id;
            $event = $vehicle->exists ? 'transport_vehicle.updated' : 'transport_vehicle.created';
            $vehicle->save();

            activity()
                ->performedOn($vehicle)
                ->causedBy($actor)
                ->event($event)
                ->withProperties(['property_id' => $property->id, 'name' => $vehicle->name, 'mode' => $vehicle->mode->value])
                ->log($event === 'transport_vehicle.created' ? 'Vehicle added' : 'Vehicle updated');

            return $vehicle;
        });
    }
}
