<?php

namespace App\Models;

use App\Enums\OccupancyPosition;
use App\Enums\TimelineOccupancyRows;
use Database\Factories\TimelineSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Timeline choices every staff member of a property shares. A property with no row uses the defaults. The
 * personal choices stay in each browser. See docs/18-front-desk/03-stay-view.md#timeline-settings.
 *
 * @property int $id
 * @property int $property_id
 * @property OccupancyPosition $occupancy_position
 * @property TimelineOccupancyRows $occupancy_rows
 * @property int|null $default_rate_plan_id
 */
#[Fillable(['occupancy_position', 'occupancy_rows', 'default_rate_plan_id'])]
class TimelineSetting extends Model
{
    /** @use HasFactory<TimelineSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occupancy_position' => OccupancyPosition::class,
            'occupancy_rows' => TimelineOccupancyRows::class,
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function defaultRatePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class, 'default_rate_plan_id');
    }
}
