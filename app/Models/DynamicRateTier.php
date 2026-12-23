<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The change to a night's price from an occupancy up to the next tier. `percent` is signed: -10 is 10% off.
 *
 * @property int $id
 * @property int $dynamic_rate_setting_id
 * @property int $occupancy_from
 * @property string $percent
 */
#[Fillable(['occupancy_from', 'percent'])]
class DynamicRateTier extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occupancy_from' => 'integer', 'percent' => 'decimal:2'];
    }
}
