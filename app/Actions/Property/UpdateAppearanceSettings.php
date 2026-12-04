<?php

namespace App\Actions\Property;

use App\Models\Property;
use App\Models\PropertyAppearanceSetting;
use App\Models\User;

class UpdateAppearanceSettings
{
    /**
     * Save how the property's staff app looks. The first save creates the property's row. See
     * docs/02-property/06-appearance.md.
     *
     * @param  array{theme_package: string}  $attributes  Validated fields.
     */
    public function __invoke(User $actor, Property $property, array $attributes): void
    {
        $settings = $property->appearanceSetting ?? new PropertyAppearanceSetting;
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
            ->event('appearance_settings.updated')
            ->withProperties(['property_id' => $property->id, 'changed' => array_keys($changes)])
            ->log('Appearance settings updated');
    }
}
