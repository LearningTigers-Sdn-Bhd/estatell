<?php

namespace App\Actions\Facilities;

use App\Enums\FacilityKind;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReorderFacilities
{
    /**
     * Set the order of one kind of the property's facilities, which the Timeline View also uses.
     *
     * Only available facilities are ordered, as the settings lists show them; unavailable ones keep their position
     * and are listed after them, like Charge items. `position` is one sequence per property, so the given kind takes
     * the places its rows already hold and the other kind keeps its own. Returns false, and saves nothing, unless the
     * ids are exactly the property's available facilities of that kind. See docs/33-facilities/07-activities.md.
     *
     * @param  list<int>  $orderedIds
     */
    public function __invoke(Property $property, User $actor, FacilityKind $kind, array $orderedIds): bool
    {
        return DB::transaction(function () use ($property, $actor, $kind, $orderedIds): bool {
            $available = $property->facilities()->where('active', true)->ordered()->lockForUpdate()->get(['id', 'kind']);
            $current = $available->where('kind', $kind)->modelKeys();

            if (count($orderedIds) !== count($current) || array_diff($orderedIds, $current) !== [] || array_diff($current, $orderedIds) !== []) {
                return false;
            }

            $next = $orderedIds;

            foreach ($available->values() as $index => $facility) {
                $id = $facility->kind === $kind ? array_shift($next) : $facility->id;
                $property->facilities()->whereKey($id)->update(['position' => $index + 1]);
            }

            activity()
                ->causedBy($actor)
                ->event('facility.reordered')
                ->withProperties(['property_id' => $property->id, 'kind' => $kind->value, 'order' => $orderedIds])
                ->log('Facilities reordered');

            return true;
        });
    }
}
