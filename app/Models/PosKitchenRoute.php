<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PosKitchenRouteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The station one outlet cooks a category or an item at. Exactly one of the two is set.
 *
 * @property int $id
 * @property int $property_id
 * @property int $pos_outlet_id
 * @property int|null $pos_category_id
 * @property int|null $pos_item_id
 * @property int $kitchen_station_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'pos_outlet_id', 'pos_category_id', 'pos_item_id', 'kitchen_station_id'])]
class PosKitchenRoute extends Model
{
    /** @use HasFactory<PosKitchenRouteFactory> */
    use HasFactory;
}
