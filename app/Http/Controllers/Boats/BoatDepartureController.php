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
use App\Enums\TransactionCategory;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Boats\BoatDepartureRequest;
use App\Models\BoatDeparture;
use App\Models\ChargeItem;
use App\Models\MealPeriod;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportVehicle;
use App\Services\Boats\BoatTripUsage;
use App\Services\Boats\DepartureMeals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BoatDepartureController extends Controller
{
    /**
     * The Boats settings item opens the departures. There are no other tabs yet.
     */
    public function redirectToDepartures(Property $property): RedirectResponse
    {
        return to_route('settings.boats.departures.index', $property);
    }

    /**
     * Sends every departure in leave-time order, with its fare and meals, the active meal periods for the Meals header
     * and the form preview, and the property's Transport charge items as fare choices.
     */
    public function index(Property $property, BoatTripUsage $boatTripUsage, DepartureMeals $departureMeals): Response
    {
        abort_if($property->settings === null, 404);

        $upcoming = $boatTripUsage->upcomingBookingCounts($property, $boatTripUsage->businessDate($property));
        $mealPeriods = $property->mealPeriods()
            ->active()
            ->ordered()
            ->get()
            ->map(fn (MealPeriod $mealPeriod): MealPeriodData => MealPeriodData::fromModel($mealPeriod))
            ->all();

        return Inertia::render('settings/boats/departures', [
            'modes' => Transportation::modeValues($property),
            'departures' => $property->boatDepartures()
                ->with(['chargeItem', 'defaultBoat', 'crew'])
                ->ordered()
                ->get()
                ->map(fn (BoatDeparture $boatDeparture): BoatDepartureData => BoatDepartureData::fromModel(
                    $boatDeparture,
                    $upcoming[$boatDeparture->id] ?? 0,
                    $departureMeals->forDeparture($boatDeparture, $mealPeriods),
                ))
                ->all(),
            'mealPeriods' => $mealPeriods,
            'fares' => $property->chargeItems()
                ->whereHas('transactionCode', fn ($query) => $query->where('category', TransactionCategory::Transport->value))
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

    public function store(BoatDepartureRequest $request, Property $property, CreateBoatDeparture $createBoatDeparture): RedirectResponse
    {
        $createBoatDeparture($property, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Boat departure added.')]);

        return to_route('settings.boats.departures.index', $property);
    }

    /**
     * The Available switch sends the full row with a new `active`, so the toast names the change. Other saves say "saved".
     */
    public function update(BoatDepartureRequest $request, Property $property, BoatDeparture $boatDeparture, UpdateBoatDeparture $updateBoatDeparture): RedirectResponse
    {
        $wasActive = $boatDeparture->active;

        $result = $updateBoatDeparture($request->user(), $boatDeparture, $request->validated());

        if ($result->isRefused()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Boat trips use this departure, so its direction cannot change.')]);

            return to_route('settings.boats.departures.index', $property);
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

        return to_route('settings.boats.departures.index', $property);
    }

    public function destroy(Request $request, Property $property, BoatDeparture $boatDeparture, DeleteBoatDeparture $deleteBoatDeparture): RedirectResponse
    {
        $result = $deleteBoatDeparture($request->user(), $boatDeparture);

        if ($result->isRefused()) {
            $message = $result->refusal === BoatDepartureResult::REFUSAL_DEPARTURE_HAS_SAILINGS
                ? __('Boats or crew are set on dates for this departure. Turn it off instead.')
                : __('Boat trips use this departure. Turn it off instead.');
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return to_route('settings.boats.departures.index', $property);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Boat departure deleted.')]);

        return to_route('settings.boats.departures.index', $property);
    }
}
