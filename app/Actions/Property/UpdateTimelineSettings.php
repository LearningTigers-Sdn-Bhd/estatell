<?php

namespace App\Actions\Property;

use App\Models\Property;
use App\Models\TimelineSetting;
use App\Models\User;

class UpdateTimelineSettings
{
    /**
     * Save the Timeline choices every staff member shares. The first save creates the property's row. See
     * docs/18-front-desk/03-stay-view.md#timeline-settings.
     *
     * @param  array{occupancy_position?: string, occupancy_rows?: string, default_rate_plan_id?: int|null}  $attributes  Validated fields.
     */
    public function __invoke(User $actor, Property $property, array $attributes): void
    {
        $settings = $property->timelineSetting ?? new TimelineSetting(['property_id' => $property->id]);
        $settings->property_id = $property->id;
        $settings->fill($attributes);
        $changes = $settings->getDirty();
        unset($changes['property_id']);

        if ($changes === []) {
            return;
        }

        $settings->save();

        activity()
            ->performedOn($settings)
            ->causedBy($actor)
            ->event('timeline_settings.updated')
            ->withProperties(['property_id' => $property->id, 'changed' => array_keys($changes)])
            ->log('Timeline settings updated');
    }
}
