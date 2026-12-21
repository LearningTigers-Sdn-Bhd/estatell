<?php

namespace App\Http\Middleware;

use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A Channel Manager only property opens only the pages its product allows (`PropertyProduct::allowedRoutes()`); any other
 * property page answers 404. Its dashboard opens the Channel Manager instead. See docs/01-platform/12-channel-manager-only.md.
 */
class EnsureProductAllowsPage
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        if (! $property instanceof Property) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        abort_unless($property->product->allowsRoute($routeName), 404);

        if ($routeName === 'dashboard' && $property->product->allowedRoutes() !== null) {
            return to_route('channel-manager.overview', ['property' => $property->code]);
        }

        return $next($request);
    }
}
