<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The change to the price of nights on a holiday or event: every date of a calendar, or one date. Exactly one of the two
 * is set. `percent` is signed: -10 is 10% off.
 *
 * @property int $id
 * @property int $dynamic_rate_setting_id
 * @property int|null $market_calendar_id
 * @property int|null $market_date_id
 * @property string $percent
 * @property-read MarketDate|null $marketDate
 */
#[Fillable(['market_calendar_id', 'market_date_id', 'percent'])]
class DynamicRateHoliday extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['percent' => 'decimal:2'];
    }

    /** @return BelongsTo<MarketDate, $this> */
    public function marketDate(): BelongsTo
    {
        return $this->belongsTo(MarketDate::class);
    }
}
