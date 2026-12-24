<?php

namespace App\Http\Middleware;

use App\Features\MarketCalendar;
use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to the staff Holidays and events routes while the property's MarketCalendar feature is off.
 * See docs/08-rates/05-market-calendar.md#feature-flag.
 */
class EnsureMarketCalendarIsActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property && Feature::for($property)->active(MarketCalendar::class), 404);

        return $next($request);
    }
}
