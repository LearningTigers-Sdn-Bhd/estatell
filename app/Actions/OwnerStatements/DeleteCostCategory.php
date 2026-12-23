<?php

namespace App\Actions\OwnerStatements;

use App\Models\CustomCostCategory;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteCostCategory
{
    /** Refused while an active cost has the category. Archived costs keep the name. Returns why it was refused, or null. */
    public function __invoke(User $actor, Property $property, CustomCostCategory $category): ?string
    {
        return DB::transaction(function () use ($actor, $property, $category): ?string {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $category = $property->customCostCategories()->findOrFail($category->id);

            if ($category->costs()->active()->exists()) {
                return __('Costs use this category. Move them to another category first.');
            }

            $category->delete();

            activity()->performedOn($category)->causedBy($actor)->event('cost-category.deleted')
                ->withProperties(['property_id' => $property->id, 'name' => $category->name])
                ->log(__('Cost category deleted.'));

            return null;
        });
    }
}
