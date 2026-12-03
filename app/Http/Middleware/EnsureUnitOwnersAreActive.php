<?php

namespace App\Http\Middleware;

use App\Features\UnitOwners;
use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to the staff Unit owners routes while the property's UnitOwners feature is off.
 * See docs/36-unit-owners/01-overview.md#feature-flag.
 */
class EnsureUnitOwnersAreActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property && Feature::for($property)->active(UnitOwners::class), 404);

        return $next($request);
    }
}
