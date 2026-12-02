<?php

namespace App\Actions\Property;

use App\Models\Property;
use App\Models\User;

class UpdatePrintSettings
{
    /**
     * Save the font, the font size, the table style, the footer text and the payment notes of the property's PDFs.
     *
     * @param  array<string, mixed>  $attributes  Validated font, font_size, table_style, footer_text and bank_details.
     */
    public function __invoke(User $actor, Property $property, array $attributes): void
    {
        $printSetting = $property->printSetting;
        $printSetting->fill($attributes);
        $changes = $printSetting->getDirty();

        if ($changes === []) {
            return;
        }

        $printSetting->save();

        activity()
            ->performedOn($printSetting)
            ->causedBy($actor)
            ->event('print_settings.updated')
            ->withProperties(['property_id' => $property->id, 'changed' => array_keys($changes)])
            ->log('Print settings updated');
    }
}
