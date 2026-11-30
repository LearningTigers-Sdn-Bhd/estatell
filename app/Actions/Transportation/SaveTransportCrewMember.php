<?php

namespace App\Actions\Transportation;

use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveTransportCrewMember
{
    /**
     * Add a person to the property's crew list (skippers, boat crew and drivers), or change one (`$crewMember`). A crew
     * member is never deleted, so the runs they worked keep their name; turning them off hides them from the pickers.
     * Logs `transport_crew.created` or `transport_crew.updated`. See docs/24-transportation/07-transportation.md#settings.
     *
     * @param  array{name: string, phone: ?string, works_for: ?string, active: bool}  $attributes
     */
    public function __invoke(User $actor, Property $property, array $attributes, ?TransportCrewMember $crewMember = null): TransportCrewMember
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $crewMember): TransportCrewMember {
            $crewMember ??= new TransportCrewMember;
            $crewMember->fill($attributes);
            $crewMember->property_id = $property->id;
            $event = $crewMember->exists ? 'transport_crew.updated' : 'transport_crew.created';
            $crewMember->save();

            activity()
                ->performedOn($crewMember)
                ->causedBy($actor)
                ->event($event)
                ->withProperties(['property_id' => $property->id, 'name' => $crewMember->name])
                ->log($event === 'transport_crew.created' ? 'Crew member added' : 'Crew member updated');

            return $crewMember;
        });
    }
}
