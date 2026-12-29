<?php

namespace App\Actions\Property;

use App\Models\Property;
use App\Models\PropertyDocumentPrefixHistory;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ChangeDocumentPrefix
{
    /**
     * Give the property another document prefix and log it. New documents use it at once, the running numbers continue,
     * and issued documents keep their references. The old prefix stays in the history, so only this property can take it
     * again. Returns false when another property holds or held the prefix. Setting the current prefix does nothing.
     */
    public function __invoke(User $admin, Property $property, string $prefix): bool
    {
        try {
            return DB::transaction(function () use ($admin, $property, $prefix): bool {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);
                $oldPrefix = $property->document_prefix;

                if ($oldPrefix === $prefix) {
                    return true;
                }

                $takenByAnother = PropertyDocumentPrefixHistory::query()
                    ->where('prefix', $prefix)
                    ->where('property_id', '!=', $property->id)
                    ->exists();

                if ($takenByAnother) {
                    return false;
                }

                PropertyDocumentPrefixHistory::query()->firstOrCreate(['property_id' => $property->id, 'prefix' => $prefix]);
                $property->forceFill(['document_prefix' => $prefix])->save();

                activity()
                    ->performedOn($property)
                    ->causedBy($admin)
                    ->event('property.document-prefix-changed')
                    ->withProperties(['from' => $oldPrefix, 'to' => $prefix])
                    ->log('Document prefix changed');

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
