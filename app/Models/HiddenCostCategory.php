<?php

namespace App\Models;

use App\Enums\PropertyCostCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A built-in cost category the property turned off. Saved as hidden, so a new built-in category shows by itself.
 *
 * @property int $id
 * @property int $property_id
 * @property PropertyCostCategory $category
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['category'])]
class HiddenCostCategory extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['category' => PropertyCostCategory::class];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
