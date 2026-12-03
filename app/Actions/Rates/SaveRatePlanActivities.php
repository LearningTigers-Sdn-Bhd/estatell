<?php

namespace App\Actions\Rates;

use App\Enums\PricingBasis;
use App\Models\Facility;
use App\Models\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveRatePlanActivities
{
    /**
     * Replace the package's suggested activities with the given list, in order. Rows with an `id` are updated, rows
     * without one are added, and rows left out are removed. They only pre-fill the booking form.
     *
     * Returns false for an archived plan or one that is not a package, an `id` that is not the plan's, a facility that is
     * not the property's, or a session that is not the facility's. An inactive facility is refused unless the plan
     * already uses it. A save that changes nothing is not logged. See docs/09-packages/03-package-activities.md.
     *
     * @param  list<array{id: int|null, facility_id: int, facility_session_id: int|null, day_offset: int, is_default_selected: bool}>  $activities
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $activities): bool
    {
        return DB::transaction(function () use ($actor, $ratePlan, $activities): bool {
            $ratePlan = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($ratePlan->archived_at !== null || $ratePlan->pricing_basis !== PricingBasis::Package) {
                return false;
            }

            $existing = $ratePlan->activities()->get()->keyBy('id');
            $givenIds = array_filter(array_column($activities, 'id'), fn (?int $id): bool => $id !== null);

            if (array_diff($givenIds, $existing->keys()->all()) !== []) {
                return false;
            }

            $facilities = Facility::query()->where('property_id', $ratePlan->property_id)
                ->whereIn('id', array_column($activities, 'facility_id'))
                ->with('sessions')
                ->get()->keyBy('id');
            $changed = false;

            foreach ($activities as $position => $activity) {
                $row = $activity['id'] === null ? null : $existing->get($activity['id']);
                $facility = $facilities->get($activity['facility_id']);

                if ($facility === null || (! $facility->active && $row?->facility_id !== $facility->id)) {
                    return false;
                }

                if ($activity['facility_session_id'] !== null && ! $facility->sessions->contains('id', $activity['facility_session_id'])) {
                    return false;
                }

                $attributes = [
                    'facility_id' => $facility->id,
                    'facility_session_id' => $activity['facility_session_id'],
                    'day_offset' => $activity['day_offset'],
                    'is_default_selected' => $activity['is_default_selected'],
                    'position' => $position,
                ];

                if ($row === null) {
                    $created = $ratePlan->activities()->make($attributes);
                    $created->property_id = $ratePlan->property_id;
                    $created->save();
                    $changed = true;
                } elseif ($row->only(array_keys($attributes)) !== $attributes) {
                    $row->update($attributes);
                    $changed = true;
                }
            }

            $removed = $existing->keys()->diff($givenIds);

            if ($removed->isNotEmpty()) {
                $ratePlan->activities()->whereIn('id', $removed->all())->delete();
                $changed = true;
            }

            if ($changed) {
                activity()
                    ->performedOn($ratePlan)
                    ->causedBy($actor)
                    ->event('rate_plan.activities_updated')
                    ->withProperties(['property_id' => $ratePlan->property_id])
                    ->log('Rate plan activities updated');
            }

            return true;
        });
    }
}
