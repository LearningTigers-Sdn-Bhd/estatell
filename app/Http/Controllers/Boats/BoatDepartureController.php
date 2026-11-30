<?php

namespace App\Http\Controllers\Boats;

use App\Actions\Boats\BoatDepartureResult;
use App\Actions\Boats\CreateBoatDeparture;
use App\Actions\Boats\DeleteBoatDeparture;
use App\Actions\Boats\UpdateBoatDeparture;
use App\Data\Boats\BoatCrewMemberData;
use App\Data\Boats\BoatData;
use App\Data\Boats\BoatDepartureData;
use App\Data\Boats\BoatFareData;
use App\Data\Meals\MealPeriodData;
use App\Data\Property\CurrencyData;
use App\Data\Transportation\TransportRouteData;
use App\Data\Transportation\TransportRouteSwitchData;
use App\Enums\ChargingUnit;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Boats\BoatDepartureRequest;
use App\Models\ChargeItem;
use App\Models\MealPeriod;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Services\Boats\BoatTripUsage;
use App\Services\Boats\DepartureMeals;
use App\Services\Transportation\TransportFares;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A boat route's Schedule on Settings › Transportation › Routes. See docs/24-transportation/07-transportation.md#settings.
 */
class BoatDepartureController extends Controller
{
    /**
     * A boat route's Schedule: its departures in leave-time order, with their fare and meals, the route's defaults that a
     * blank departure field takes, the active meal periods for the Meals header and the form preview, and the property's
     * Transport charge items as fare choices. A road route has no schedule.
     */
    public function index(Property $property, TransportRoute $transportRoute, BoatTripUsage $boatTripUsage, DepartureMeals $departureMeals, TransportFares $fares): Response
    {
        $this->ensureBoatRoute($property, $transportRoute);
        abort_if($property->settings === null, 404);
        $transportRoute->load(['perPersonChargeItem.transactionCode', 'privateChargeItem.transactionCode', 'defaultVehicle'])->loadCount('departures');

        $upcoming = $boatTripUsage->upcomingBookingCounts($property, $boatTripUsage->businessDate($property));
        $mealPeriods = $property->mealPeriods()
            ->active()
            ->ordered()
            ->get()
            ->map(fn (MealPeriod $mealPeriod): MealPeriodData => MealPeriodData::fromModel($mealPeriod))
            ->all();

        return Inertia::render('settings/transportation/schedule', [
            'route' => TransportRouteData::fromModel($transportRoute),
            'routeSwitch' => TransportRouteSwitchData::forProperty($property),
            'departures' => $transportRoute->departures()
                ->with(['chargeItem', 'defaultBoat', 'crew'])
                ->ordered()
                ->get()
                ->map(fn (TransportDeparture $boatDeparture): BoatDepartureData => BoatDepartureData::fromModel(
                    $boatDeparture,
                    $upcoming[$boatDeparture->id] ?? 0,
                    $departureMeals->forDeparture($boatDeparture, $mealPeriods),
                ))
                ->all(),
            'mealPeriods' => $mealPeriods,
            'fares' => $fares->query($property)
                ->where('charging_unit', ChargingUnit::PerGuest->value)
                ->orderByDesc('active')
                ->ordered()
                ->get()
                ->map(fn (ChargeItem $chargeItem): BoatFareData => BoatFareData::fromModel($chargeItem))
                ->all(),
            'boats' => TransportVehicle::query()->ofMode(TransportMode::Boat)
                ->where('property_id', $property->id)
                ->where('active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (TransportVehicle $boat): BoatData => BoatData::fromModel($boat))
                ->all(),
            'crew' => TransportCrewMember::query()
                ->where('property_id', $property->id)
                ->orderByDesc('active')
                ->orderBy('name')
                ->get()
                ->map(fn (TransportCrewMember $crewMember): BoatCrewMemberData => BoatCrewMemberData::fromModel($crewMember))
                ->all(),
            'directions' => TransportDirection::options(TransportMode::Boat),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    public function store(BoatDepartureRequest $request, Property $property, TransportRoute $transportRoute, CreateBoatDeparture $createBoatDeparture): RedirectResponse
    {
        $this->ensureBoatRoute($property, $transportRoute);
        $createBoatDeparture($property, $request->user(), $transportRoute, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Boat departure added.')]);

        return $this->toSchedule($property, $transportRoute);
    }

    /**
     * The Available switch sends the full row with a new `active`, so the toast names the change. Other saves say "saved".
     */
    public function update(BoatDepartureRequest $request, Property $property, TransportRoute $transportRoute, TransportDeparture $departure, UpdateBoatDeparture $updateBoatDeparture): RedirectResponse
    {
        $this->ensureBoatRoute($property, $transportRoute);
        $boatDeparture = $departure;
        $wasActive = $boatDeparture->active;

        $result = $updateBoatDeparture($request->user(), $boatDeparture, $request->validated());

        if ($result->isRefused()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Boat trips use this departure, so its direction cannot change.')]);

            return $this->toSchedule($property, $transportRoute);
        }

        $boatDeparture->refresh();
        $isActive = $request->boolean('active', $wasActive);

        if ($isActive !== $wasActive) {
            $time = substr($boatDeparture->leaves_at, 0, 5);
            $direction = Str::lower($boatDeparture->direction->label(TransportMode::Boat));
            $message = $isActive
                ? __(':time :direction is available.', ['time' => $time, 'direction' => $direction])
                : __(':time :direction is unavailable.', ['time' => $time, 'direction' => $direction]);

            Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Boat departure saved.')]);
        }

        return $this->toSchedule($property, $transportRoute);
    }

    public function destroy(Request $request, Property $property, TransportRoute $transportRoute, TransportDeparture $departure, DeleteBoatDeparture $deleteBoatDeparture): RedirectResponse
    {
        $this->ensureBoatRoute($property, $transportRoute);
        $boatDeparture = $departure;
        $result = $deleteBoatDeparture($request->user(), $boatDeparture);

        if ($result->isRefused()) {
            $message = $result->refusal === BoatDepartureResult::REFUSAL_DEPARTURE_HAS_SAILINGS
                ? __('Boats or crew are set on dates for this departure. Turn it off instead.')
                : __('Boat trips use this departure. Turn it off instead.');
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return $this->toSchedule($property, $transportRoute);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Boat departure deleted.')]);

        return $this->toSchedule($property, $transportRoute);
    }

    /** A schedule is a boat route's, while the property uses boats. */
    private function ensureBoatRoute(Property $property, TransportRoute $transportRoute): void
    {
        abort_unless($transportRoute->mode === TransportMode::Boat && Transportation::allows($property, TransportMode::Boat), 404);
    }

    private function toSchedule(Property $property, TransportRoute $transportRoute): RedirectResponse
    {
        return to_route('settings.transportation.routes.schedule', ['property' => $property, 'transportRoute' => $transportRoute]);
    }
}
