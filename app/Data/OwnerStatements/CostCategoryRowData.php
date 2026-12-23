<?php

namespace App\Data\OwnerStatements;

use App\Models\CustomCostCategory;
use App\Models\Property;
use Spatie\LaravelData\Data;

/** One of the property's own cost categories, with the number of active costs that have it. */
class CostCategoryRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public int $costs,
    ) {}

    /** @return list<self> */
    public static function forProperty(Property $property): array
    {
        $costs = $property->propertyCosts()->active()->toBase()
            ->selectRaw('category, count(*) as costs')->groupBy('category')->pluck('costs', 'category');

        return array_values($property->customCostCategories()->orderBy('name')->get()
            ->map(fn (CustomCostCategory $category): self => new self($category->id, $category->name, (int) ($costs[$category->name] ?? 0)))
            ->all());
    }
}
