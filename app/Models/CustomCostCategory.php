<?php

namespace App\Models;

use App\Enums\PropertyCostCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cost category the property added itself, next to the built-in `PropertyCostCategory` ones. `property_costs.category`
 * holds its name, so a rename also updates the costs.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name'])]
class CustomCostCategory extends Model
{
    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return Builder<PropertyCost> */
    public function costs(): Builder
    {
        return PropertyCost::query()->where('property_id', $this->property_id)->where('category', $this->name);
    }

    /** True when a built-in category or another one of the property has the name, ignoring case. */
    public static function nameTaken(Property $property, string $name, ?int $exceptId = null): bool
    {
        $lower = mb_strtolower($name);

        return array_any(PropertyCostCategory::cases(), fn (PropertyCostCategory $case): bool => $case->value === $lower || mb_strtolower($case->label()) === $lower)
            || $property->customCostCategories()->whereRaw('lower(name) = ?', [$lower])
                ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
                ->exists();
    }
}
