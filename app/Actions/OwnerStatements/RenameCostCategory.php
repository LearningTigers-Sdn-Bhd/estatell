<?php

namespace App\Actions\OwnerStatements;

use App\Models\CustomCostCategory;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RenameCostCategory
{
    /**
     * Renames the category and every cost that has it, archived ones too. Issued statements keep the old name in their
     * snapshot. Returns why it was refused, or null.
     */
    public function __invoke(User $actor, Property $property, CustomCostCategory $category, string $name): ?string
    {
        return DB::transaction(function () use ($actor, $property, $category, $name): ?string {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $category = $property->customCostCategories()->findOrFail($category->id);

            if (CustomCostCategory::nameTaken($property, $name, $category->id)) {
                return __('Another cost category already uses this name.');
            }

            if ($category->name === $name) {
                return null;
            }

            $previous = $category->name;
            $category->costs()->update(['category' => $name]);
            $category->update(['name' => $name]);

            activity()->performedOn($category)->causedBy($actor)->event('cost-category.renamed')
                ->withProperties(['property_id' => $property->id, 'from' => $previous, 'to' => $name])
                ->log(__('Cost category renamed.'));

            return null;
        });
    }
}
