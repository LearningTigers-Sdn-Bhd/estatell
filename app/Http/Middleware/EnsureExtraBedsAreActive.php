<?php

namespace App\Http\Middleware;

use App\Features\ExtraBeds;
use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to the Extra beds routes while the property's ExtraBeds feature is off.
 * See docs/39-extra-beds/01-overview.md#feature-flag.
 */
class EnsureExtraBedsAreActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property && Feature::for($property)->active(ExtraBeds::class), 404);

        return $next($request);
    }
}
