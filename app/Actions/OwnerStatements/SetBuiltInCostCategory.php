<?php

namespace App\Actions\OwnerStatements;

use App\Enums\PropertyCostCategory;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetBuiltInCostCategory
{
    /** Turns a built-in category on or off in the cost form. Costs that have it keep it. */
    public function __invoke(User $actor, Property $property, PropertyCostCategory $category, bool $active): void
    {
        DB::transaction(function () use ($actor, $property, $category, $active): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $hidden = $property->hiddenCostCategories()->where('category', $category)->first();

            if ($active === ($hidden === null)) {
                return;
            }

            $active ? $hidden?->delete() : $property->hiddenCostCategories()->create(['category' => $category]);

            activity()->performedOn($property)->causedBy($actor)->event('cost-category.built-in-set')
                ->withProperties(['property_id' => $property->id, 'category' => $category->value, 'active' => $active])
                ->log($active ? __('Cost category turned on.') : __('Cost category turned off.'));
        });
    }
}
