<?php

namespace App\Http\Middleware;

use App\Enums\PropertyStatus;
use App\Enums\UnitOwnerLinkStatus;
use App\Features\UnitOwners;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a unit owner login into `/owner/{property:code}` when they have an Active link at that property, the unit owner
 * is not archived, the property is Live and the UnitOwners feature is on. Everyone else gets a 404, so the pages stay
 * hidden. The link is read on every request, so a revoked link or an archived owner loses access at once. Sets the
 * `property` URL default and keeps the link as the request attribute `unitOwnerLink`.
 * See docs/36-unit-owners/04-owner-portal.md#access.
 */
class EnsureUnitOwnerAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw new AuthenticationException(redirectTo: route('login'));
        }

        $property = $request->route('property');

        abort_unless($property instanceof Property && $user->is_unit_owner && $user->deactivated_at === null, 404);
        abort_unless($property->status === PropertyStatus::Live && Feature::for($property)->active(UnitOwners::class), 404);

        $link = UnitOwnerUser::query()
            ->where('user_id', $user->id)
            ->where('property_id', $property->id)
            ->where('status', UnitOwnerLinkStatus::Active->value)
            ->whereHas('unitOwner', fn ($owners) => $owners->whereNull('archived_at')->where('property_id', $property->id))
            ->with('unitOwner', 'property')
            ->first();

        abort_unless($link instanceof UnitOwnerUser, 404);

        $request->attributes->set('unitOwnerLink', $link);
        URL::defaults(['property' => $property->code]);

        return $next($request);
    }
}
