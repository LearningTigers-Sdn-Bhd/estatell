<?php

namespace App\Http\Controllers\UnitOwners;

use App\Data\Property\CurrencyData;
use App\Data\UnitOwners\OwnerPropertyData;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Services\UnitOwners\OwnerDashboardStats;
use App\Services\UnitOwners\OwnerProperties;
use App\Services\UnitOwners\OwnerStays;
use App\Services\UnitOwners\UnitOwnerScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerController extends Controller
{
    public function index(Request $request, OwnerProperties $properties): Response|RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->is_unit_owner && $user->deactivated_at === null, 404);

        $links = $properties->activeLinks($user);
        $invitations = $properties->invitations($user);

        if ($links->count() === 1 && $invitations === []) {
            return to_route('owner.show', ['property' => $links->sole()->property->code]);
        }

        return Inertia::render('owner/index', [
            'invitations' => $invitations,
            'properties' => $links->map(fn (UnitOwnerUser $link): OwnerPropertyData => $properties->card($link))->all(),
        ]);
    }

    public function show(Request $request, Property $property, OwnerProperties $properties, OwnerDashboardStats $stats, OwnerStays $stays): Response
    {
        $link = $request->attributes->get('unitOwnerLink');

        abort_unless($link instanceof UnitOwnerUser && $link->unitOwner->property_id === $property->id, 404);

        $property->loadMissing('settings');
        $scope = UnitOwnerScope::forLink($link);
        $today = $properties->today($property);
        $showAmounts = $property->settings->unit_owner_show_amounts ?? false;

        return Inertia::render('owner/show', [
            'propertyName' => $property->name,
            'propertyCode' => $property->code,
            'ownerName' => $scope->owner()->name,
            'units' => $properties->units($scope, $today),
            'nightlyBookings' => $stats->nightlyBookings($scope, $today),
            'stats' => $stats->for($scope, $today, $showAmounts),
            'upcoming' => $stays->upcoming($scope, $today, limit: 5, showAmounts: $showAmounts),
            'showAmounts' => $showAmounts,
            'currency' => CurrencyData::forProperty($property),
        ]);
    }
}
