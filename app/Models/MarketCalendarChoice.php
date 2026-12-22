<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether a property wants a shared calendar on its rate calendar. Without a row, `shown_at_first` of the calendar counts.
 *
 * @property int $id
 * @property int $property_id
 * @property int $market_calendar_id
 * @property bool $shown
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'market_calendar_id', 'shown'])]
class MarketCalendarChoice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['shown' => 'boolean'];
    }
}
