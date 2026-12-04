<?php

namespace App\Models;

use App\Enums\ThemePackage;
use Database\Factories\PropertyAppearanceSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How a property's staff app looks. A property with no row uses the defaults. Light or dark mode stays each
 * person's own choice. See docs/02-property/06-appearance.md.
 *
 * @property int $id
 * @property int $property_id
 * @property ThemePackage $theme_package
 */
#[Fillable(['theme_package'])]
class PropertyAppearanceSetting extends Model
{
    /** @use HasFactory<PropertyAppearanceSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'theme_package' => ThemePackage::class,
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
