<?php

namespace App\Models;

use Database\Factories\DynamicRateSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Whether a property's prices follow its occupancy and the holidays, and for which plans and room types. A property with no row has it
 * off. See docs/08-rates/06-dynamic-rates.md.
 *
 * @property int $id
 * @property int $property_id
 * @property bool $enabled
 */
#[Fillable(['enabled'])]
class DynamicRateSetting extends Model
{
    /** @use HasFactory<DynamicRateSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<DynamicRateTier, $this> */
    public function tiers(): HasMany
    {
        return $this->hasMany(DynamicRateTier::class)->orderBy('occupancy_from');
    }

    /** @return HasMany<DynamicRateHoliday, $this> */
    public function holidays(): HasMany
    {
        return $this->hasMany(DynamicRateHoliday::class)->orderBy('id');
    }

    /** @return BelongsToMany<RatePlan, $this> */
    public function ratePlans(): BelongsToMany
    {
        return $this->belongsToMany(RatePlan::class, 'dynamic_rate_plans');
    }

    /** @return BelongsToMany<RoomType, $this> */
    public function roomTypes(): BelongsToMany
    {
        return $this->belongsToMany(RoomType::class, 'dynamic_rate_room_types');
    }
}
