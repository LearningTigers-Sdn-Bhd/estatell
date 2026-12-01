<?php

namespace App\Actions\Transportation;

use App\Models\TransportCrewMember;
use App\Models\User;
use App\Services\Transportation\TransportCrewUsage;
use Illuminate\Support\Facades\DB;

class DeleteTransportCrewMember
{
    public function __construct(private TransportCrewUsage $usage) {}

    /**
     * Take the person off every departure's default crew, turn them off and soft delete them. They leave Settings and
     * the pick lists; past trips keep them, and their name is free again. Logs `transport_crew.deleted`.
     * See docs/soft-delete.md.
     *
     * Returns false, without writing or logging, while a trip from the business date on that is not cancelled has them.
     */
    public function __invoke(User $actor, TransportCrewMember $crewMember): bool
    {
        return DB::transaction(function () use ($actor, $crewMember): bool {
            $crewMember = TransportCrewMember::query()->lockForUpdate()->findOrFail($crewMember->id);

            if ($this->usage->hasUpcoming($crewMember)) {
                return false;
            }

            $departureCount = DB::table('transport_departure_crew')->where('transport_crew_id', $crewMember->id)->delete();

            $crewMember->active = false;
            $crewMember->save();
            $crewMember->delete();

            activity()
                ->performedOn($crewMember)
                ->causedBy($actor)
                ->event('transport_crew.deleted')
                ->withProperties(['property_id' => $crewMember->property_id, 'name' => $crewMember->name, 'departures' => $departureCount])
                ->log('Crew member deleted');

            return true;
        });
    }
}
