<?php

namespace App\Actions\Facilities;

use App\Models\FacilityBoat;
use App\Models\User;
use App\Services\Facilities\FacilityCrewUsage;
use Illuminate\Support\Facades\DB;

class DeleteFacilityBoat
{
    public function __construct(private FacilityCrewUsage $usage) {}

    /**
     * Turn the boat off and soft delete it. It leaves Settings and the pick lists; past sessions keep it, and its name is
     * free again. Logs `facility_boat.deleted`. See docs/soft-delete.md.
     *
     * Returns false, without writing or logging, while a session from the business date on has it.
     */
    public function __invoke(User $actor, FacilityBoat $boat): bool
    {
        return DB::transaction(function () use ($actor, $boat): bool {
            $boat = FacilityBoat::query()->lockForUpdate()->findOrFail($boat->id);

            if ($this->usage->boatHasUpcoming($boat)) {
                return false;
            }

            $boat->active = false;
            $boat->save();
            $boat->delete();

            activity()
                ->performedOn($boat)
                ->causedBy($actor)
                ->event('facility_boat.deleted')
                ->withProperties(['property_id' => $boat->property_id, 'name' => $boat->name])
                ->log('Boat deleted');

            return true;
        });
    }
}
