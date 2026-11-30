<?php

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\SaveTransportVehicle;
use App\Data\Transportation\TransportVehicleData;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportVehicleRequest;
use App\Models\Property;
use App\Models\TransportVehicle;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Transportation › Vehicles: the boats and road vehicles of the modes the property uses.
 * See docs/24-transportation/07-transportation.md#settings.
 */
class TransportVehicleController extends Controller
{
    /**
     * The first tab of Settings › Transportation: Routes for road, else Departures.
     */
    public function redirectToFirstTab(Property $property): RedirectResponse
    {
        return match (true) {
            Transportation::allows($property, TransportMode::Road) => to_route('settings.transfers.routes.index', $property),
            Transportation::allows($property, TransportMode::Boat) => to_route('settings.boats.departures.index', $property),
            default => to_route('settings.transportation.vehicles.index', $property),
        };
    }

    /** An old Boats or Transfers settings link. */
    public function redirectToIndex(Property $property): RedirectResponse
    {
        return to_route('settings.transportation.vehicles.index', $property);
    }

    public function index(Property $property): Response
    {
        $modes = Transportation::modes($property);

        return Inertia::render('settings/transportation/vehicles', [
            'modes' => Transportation::modeValues($property),
            'modeOptions' => array_map(fn (TransportMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()], $modes),
            'vehicles' => TransportVehicle::query()
                ->where('property_id', $property->id)
                ->whereIn('mode', array_map(fn (TransportMode $mode): string => $mode->value, $modes))
                ->orderBy('mode')
                ->orderBy('name')
                ->get()
                ->map(fn (TransportVehicle $vehicle): TransportVehicleData => TransportVehicleData::fromModel($vehicle))
                ->all(),
        ]);
    }

    public function store(TransportVehicleRequest $request, Property $property, SaveTransportVehicle $save): RedirectResponse
    {
        $vehicle = $save($request->user(), $property, $request->vehicleAttributes());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $vehicle->name])]);

        return back();
    }

    /**
     * The Available switch sends the full row with a new `active`, so the toast names the change. Other saves say "saved".
     */
    public function update(TransportVehicleRequest $request, Property $property, TransportVehicle $vehicle, SaveTransportVehicle $save): RedirectResponse
    {
        $wasActive = $vehicle->active;
        $vehicle = $save($request->user(), $property, $request->vehicleAttributes(), $vehicle);

        $message = match (true) {
            $vehicle->active && ! $wasActive => __(':name is available.', ['name' => $vehicle->name]),
            ! $vehicle->active && $wasActive => __(':name is unavailable.', ['name' => $vehicle->name]),
            default => __(':name saved.', ['name' => $vehicle->name]),
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
