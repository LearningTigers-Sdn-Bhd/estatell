<?php

namespace App\Http\Middleware;

use App\Features\Transportation;
use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to the shared Transportation routes (vehicles, crew) while the property uses no mode. The mode-only routes
 * keep the `boats` and `transfers` middleware. Shares the modes as `transportModes`, so the tabs show Boat schedules only
 * while the property uses boats.
 */
class EnsureTransportationIsActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property && Transportation::modes($property) !== [], 404);

        Inertia::share('transportModes', fn (): array => Transportation::modeValues($property));

        return $next($request);
    }
}
