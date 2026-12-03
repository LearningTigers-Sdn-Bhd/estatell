<?php

namespace App\Actions\Property;

use App\Models\Property;
use App\Models\User;

class UpdateInvoiceSettings
{
    /**
     * Save the switches the folio invoice and the AR invoice read (the Invoices page).
     *
     * @param  array<string, bool>  $attributes  Validated switches.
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
