<?php

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\SaveTransportRoute;
use App\Data\Property\CurrencyData;
use App\Data\Transportation\TransportRouteData;
use App\Data\Transportation\TransportVehicleData;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportRouteRequest;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Transportation › Routes: the boat and road routes of the modes the property uses, with their default price,
 * seats and vehicle. A boat route's departures are on its Schedule. See docs/24-transportation/07-transportation.md#settings.
 */
class TransportRouteController extends Controller
{
    /** An old Transfers › Routes or Boats › Departures link. */
    public function redirectToIndex(Property $property): RedirectResponse
    {
        return to_route('settings.transportation.routes.index', $property);
    }

    public function index(Property $property): Response
    {
        $modes = Transportation::modes($property);
        $modeValues = array_map(fn (TransportMode $mode): string => $mode->value, $modes);

        return Inertia::render('settings/transportation/routes', [
            'modes' => Transportation::modeValues($property),
            'modeOptions' => array_map(fn (TransportMode $mode): array => [
                'value' => $mode->value,
                'label' => $mode->label(),
                'perPersonLabel' => $mode->perPersonPriceLabel(),
                'privateLabel' => $mode->privatePriceLabel(),
            ], $modes),
            'routes' => TransportRoute::query()
                ->where('property_id', $property->id)
                ->whereIn('mode', $modeValues)
                ->with(['perPersonChargeItem', 'privateChargeItem', 'defaultVehicle'])
                ->withCount('departures')
                ->orderBy('mode')
                ->orderBy('name')
                ->get()
                ->map(fn (TransportRoute $route): TransportRouteData => TransportRouteData::fromModel($route))
                ->all(),
            'chargeItems' => ChargeItem::query()
                ->where('property_id', $property->id)
                ->active()
                ->whereNotNull('default_amount')
                ->ordered()
                ->get()
                ->map(fn (ChargeItem $item): array => ['value' => (string) $item->id, 'label' => $item->name])
                ->all(),
            'vehicles' => TransportVehicle::query()
                ->where('property_id', $property->id)
                ->whereIn('mode', $modeValues)
                ->where('active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (TransportVehicle $vehicle): TransportVehicleData => TransportVehicleData::fromModel($vehicle))
                ->all(),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    public function store(TransportRouteRequest $request, Property $property, SaveTransportRoute $save): RedirectResponse
    {
        $route = $save($request->user(), $property, $request->routeAttributes());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $route->name])]);

        return back();
    }

    /**
     * The Available switch sends the full row with a new `active`, so the toast names the change. Other saves say "saved".
     */
    public function update(TransportRouteRequest $request, Property $property, TransportRoute $transportRoute, SaveTransportRoute $save): RedirectResponse
    {
        $wasActive = $transportRoute->active;
        $route = $save($request->user(), $property, $request->routeAttributes(), $transportRoute);

        $message = match (true) {
            $route->active && ! $wasActive => __(':name is available.', ['name' => $route->name]),
            ! $route->active && $wasActive => __(':name is unavailable.', ['name' => $route->name]),
            default => __(':name saved.', ['name' => $route->name]),
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
