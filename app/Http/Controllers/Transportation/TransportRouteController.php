<?php

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\SaveTransportRoute;
use App\Data\Property\CurrencyData;
use App\Data\Transportation\TransportRouteData;
use App\Data\Transportation\TransportRouteSwitchData;
use App\Data\Transportation\TransportVehicleData;
use App\Enums\ChargingUnit;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportRouteRequest;
use App\Models\Property;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Services\Transportation\TransportFares;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Transportation › Routes: the boat and road routes of the modes the property uses, with their default price,
 * seats and vehicle, and each route's page (Details, and Schedule for a boat route). See docs/24-transportation/07-transportation.md#settings.
 */
class TransportRouteController extends Controller
{
    public function __construct(private TransportFares $fares) {}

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
            'modeOptions' => $this->modeOptions($modes),
            'routes' => TransportRoute::query()
                ->where('property_id', $property->id)
                ->whereIn('mode', $modeValues)
                ->with(['perPersonChargeItem.transactionCode', 'privateChargeItem.transactionCode', 'defaultVehicle'])
                ->withCount('departures')
                ->orderBy('mode')
                ->orderBy('name')
                ->get()
                ->map(fn (TransportRoute $route): TransportRouteData => TransportRouteData::fromModel($route))
                ->all(),
            'perPersonFares' => $this->fares->options($property, ChargingUnit::PerGuest),
            'privateFares' => $this->fares->options($property, ChargingUnit::PerItem),
            'vehicles' => $this->vehicles($property, $modeValues),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    /**
     * The route page's Details tab: the route's form. A route of a mode the property no longer uses is a 404.
     */
    public function show(Property $property, TransportRoute $transportRoute): Response
    {
        abort_unless(Transportation::allows($property, $transportRoute->mode), 404);
        $transportRoute->load(['perPersonChargeItem.transactionCode', 'privateChargeItem.transactionCode', 'defaultVehicle'])->loadCount('departures');

        return Inertia::render('settings/transportation/route', [
            'route' => TransportRouteData::fromModel($transportRoute),
            'routeSwitch' => TransportRouteSwitchData::forProperty($property),
            'modeOption' => $this->modeOptions([$transportRoute->mode])[0],
            // Only the fares that fit: an item the route has that is not one shows as the field's value, with a warning.
            'perPersonFares' => $this->fares->options($property, ChargingUnit::PerGuest),
            'privateFares' => $this->fares->options($property, ChargingUnit::PerItem),
            'vehicles' => $this->vehicles($property, [$transportRoute->mode->value]),
            'fareSheet' => $this->fares->sheetProps($property),
        ]);
    }

    /** A new route opens on its own page, where it is edited from then on. */
    public function store(TransportRouteRequest $request, Property $property, SaveTransportRoute $save): RedirectResponse
    {
        $route = $save($request->user(), $property, $request->routeAttributes());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $route->name])]);

        return to_route('settings.transportation.routes.show', ['property' => $property, 'transportRoute' => $route]);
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

    /**
     * @param  list<TransportMode>  $modes
     * @return list<array{value: string, label: string, perPersonLabel: string, privateLabel: string}>
     */
    private function modeOptions(array $modes): array
    {
        return array_map(fn (TransportMode $mode): array => [
            'value' => $mode->value,
            'label' => $mode->label(),
            'perPersonLabel' => $mode->perPersonPriceLabel(),
            'privateLabel' => $mode->privatePriceLabel(),
        ], $modes);
    }

    /**
     * @param  list<string>  $modeValues
     * @return list<TransportVehicleData>
     */
    private function vehicles(Property $property, array $modeValues): array
    {
        return array_values(TransportVehicle::query()
            ->where('property_id', $property->id)
            ->whereIn('mode', $modeValues)
            ->where('active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (TransportVehicle $vehicle): TransportVehicleData => TransportVehicleData::fromModel($vehicle))
            ->all());
    }
}
