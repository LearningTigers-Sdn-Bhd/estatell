<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A reminder a property was sent about a market date, so each goes out once.
 *
 * @property int $id
 * @property int $market_date_id
 * @property int $property_id
 * @property int $days_before
 * @property CarbonImmutable $created_at
 */
#[Fillable(['market_date_id', 'property_id', 'days_before'])]
class MarketDateReminder extends Model
{
    public const null UPDATED_AT = null;
}
