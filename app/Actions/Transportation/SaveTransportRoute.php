<?php

namespace App\Actions\Transportation;

use App\Models\Property;
use App\Models\TransportRoute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveTransportRoute
{
    /**
     * Add a boat or road route to the property, or change one (`$route`). The mode is set once, when it is added, and a new
     * route runs both ways; a road route that kept one direction in the move keeps it until step 11. A route is never
     * deleted, so the legs that used it keep it; turning it off hides it from the pickers. Logs `transport_route.created`
     * or `transport_route.updated`. See docs/24-transportation/07-transportation.md#settings.
     *
     * @param  array{mode?: string, name: string, place: string, minutes: ?int, seats: ?int, per_person_charge_item_id: ?int, private_charge_item_id: ?int, default_vehicle_id: ?int, active: bool}  $attributes
     */
    public function __invoke(User $actor, Property $property, array $attributes, ?TransportRoute $route = null): TransportRoute
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $route): TransportRoute {
            if ($route !== null) {
                unset($attributes['mode']);
            }

            $route ??= new TransportRoute;
            $route->fill($attributes);
            $route->property_id = $property->id;
            $event = $route->exists ? 'transport_route.updated' : 'transport_route.created';
            $route->save();

            activity()
                ->performedOn($route)
                ->causedBy($actor)
                ->event($event)
                ->withProperties(['property_id' => $property->id, 'name' => $route->name, 'mode' => $route->mode->value])
                ->log($event === 'transport_route.created' ? 'Route added' : 'Route updated');

            return $route;
        });
    }
}
