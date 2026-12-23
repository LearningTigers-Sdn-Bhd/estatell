<?php

namespace App\Actions\OwnerStatements;

use App\Models\CustomCostCategory;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateCostCategory
{
    /** Returns why it was refused, or null when the category was added. */
    public function __invoke(User $actor, Property $property, string $name): ?string
    {
        return DB::transaction(function () use ($actor, $property, $name): ?string {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            if (CustomCostCategory::nameTaken($property, $name)) {
                return __('Another cost category already uses this name.');
            }

            $category = $property->customCostCategories()->create(['name' => $name]);

            activity()->performedOn($category)->causedBy($actor)->event('cost-category.created')
                ->withProperties(['property_id' => $property->id, 'name' => $name])
                ->log(__('Cost category added.'));

            return null;
        });
    }
}
