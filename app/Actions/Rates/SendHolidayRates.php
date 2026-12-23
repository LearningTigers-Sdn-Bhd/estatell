<?php

namespace App\Actions\Rates;

use App\Events\RatesChanged;
use App\Models\DynamicRateSetting;
use App\Models\MarketCalendar;
use App\Services\Channels\ChannelAriWindow;
use Illuminate\Database\Eloquent\Builder;

class SendHolidayRates
{
    /**
     * Send the channels every price again of the properties whose dynamic rates use holidays, because the holidays that
     * count for them changed. Give the calendar that changed, the property, or both. Call it before a delete, which
     * takes the percentages with it.
     */
    public function __invoke(?MarketCalendar $calendar = null, ?int $propertyId = null): void
    {
        $propertyIds = DynamicRateSetting::query()
            ->where('enabled', true)
            ->when($propertyId !== null, fn (Builder $query): Builder => $query->where('property_id', $propertyId))
            ->whereHas('holidays', fn (Builder $query): Builder => $query->when($calendar !== null, fn (Builder $query): Builder => $query
                ->where(fn (Builder $query): Builder => $query
                    ->where('market_calendar_id', $calendar?->id)
                    ->orWhereHas('marketDate', fn (Builder $query): Builder => $query->where('market_calendar_id', $calendar?->id)))))
            ->pluck('property_id');

        foreach ($propertyIds as $id) {
            RatesChanged::dispatch($id, now()->toDateString(), now()->addDays(ChannelAriWindow::DAYS)->toDateString());
        }
    }
}
