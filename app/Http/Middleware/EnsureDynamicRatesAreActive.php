<?php

namespace App\Http\Middleware;

use App\Features\DynamicRates;
use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to the Dynamic rates routes while the property's DynamicRates feature is off.
 * See docs/08-rates/06-dynamic-rates.md#feature-flag.
 */
class EnsureDynamicRatesAreActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property && Feature::for($property)->active(DynamicRates::class), 404);

        return $next($request);
    }
}
