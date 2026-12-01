<?php

namespace App\Actions\Facilities;

use App\Models\FacilityGuide;
use App\Models\User;
use App\Services\Facilities\FacilityCrewUsage;
use Illuminate\Support\Facades\DB;

class DeleteFacilityGuide
{
    public function __construct(private FacilityCrewUsage $usage) {}

    /**
     * Turn the guide off and soft delete it. It leaves Settings and the pick lists; past sessions keep it, and its name is
     * free again. Logs `facility_guide.deleted`. See docs/soft-delete.md.
     *
     * Returns false, without writing or logging, while a session from the business date on has it.
     */
    public function __invoke(User $actor, FacilityGuide $guide): bool
    {
        return DB::transaction(function () use ($actor, $guide): bool {
            $guide = FacilityGuide::query()->lockForUpdate()->findOrFail($guide->id);

            if ($this->usage->guideHasUpcoming($guide)) {
                return false;
            }

            $guide->active = false;
            $guide->save();
            $guide->delete();

            activity()
                ->performedOn($guide)
                ->causedBy($actor)
                ->event('facility_guide.deleted')
                ->withProperties(['property_id' => $guide->property_id, 'name' => $guide->name])
                ->log('Guide deleted');

            return true;
        });
    }
}
