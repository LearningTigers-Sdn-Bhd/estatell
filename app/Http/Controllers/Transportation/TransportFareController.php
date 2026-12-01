<?php

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\CreateTransportFare;
use App\Actions\Transportation\UpdateTransportFare;
use App\Data\Transportation\TransportFareRowData;
use App\Enums\TransactionCategory;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportFareRequest;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Services\Transportation\TransportFares;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Transportation › Fares: the fares of both modes.
 * See docs/24-transportation/04-fares.md.
 */
class TransportFareController extends Controller
{
    /** An old Boats settings link. */
    public function redirectToIndex(Property $property): RedirectResponse
    {
        return to_route('settings.transportation.fares.index', $property);
    }

    /**
     * Sends every fare of the property, in the charge item order, with its usage, and what the fare Sheet needs. The
     * charter price is a boat route's private price (step 11).
     */
    public function index(Property $property, TransportFares $fares): Response
    {
        abort_if($property->settings === null, 404);

        $usage = $fares->availableCounts($property);
        $ageGroups = $property->ageGroups()->ordered()->get();

        return Inertia::render('settings/transportation/fares', [
            ...$fares->sheetProps($property),
            'modes' => Transportation::modeValues($property),
            'fares' => $fares->query($property)
                ->with(['transactionCode.applicableTaxes', 'transactionCode.versions.changedBy', 'childPrices'])
                ->orderByDesc('active')
                ->ordered()
                ->get()
                ->map(fn (ChargeItem $chargeItem): TransportFareRowData => TransportFareRowData::fromModel($chargeItem, $usage[$chargeItem->id] ?? ['departures' => 0, 'routes' => 0], $ageGroups, $property->settings->currency))
                ->all(),
        ]);
    }

    /**
     * Back to the page the Sheet was opened on: the Fares tab, or a route page, which picks the new fare from `fareAdded`.
     */
    public function store(TransportFareRequest $request, Property $property, CreateTransportFare $createFare): RedirectResponse
    {
        $fare = $createFare($property, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $fare->name])]);
        Inertia::flash('fareAdded', $fare->id);

        return back();
    }

    /**
     * The Available switch and the fare Sheet both send the fare's values; only the switch sends `active`. A refusal (an
     * available departure or route uses the fare, on turn-off) flashes an error and saves nothing.
     */
    public function update(TransportFareRequest $request, Property $property, ChargeItem $chargeItem, UpdateTransportFare $updateFare): RedirectResponse
    {
        abort_unless($chargeItem->transactionCode->category === TransactionCategory::Transport, 404);

        $wasActive = $chargeItem->active;

        if (! $updateFare($request->user(), $chargeItem, $request->validated())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This fare is used by an available route or departure. Change their fare first.')]);

            return to_route('settings.transportation.fares.index', $property);
        }

        $chargeItem->refresh();
        $isActive = $request->validated('active', $wasActive);

        if ($isActive !== $wasActive) {
            $message = $isActive
                ? __(':name is available.', ['name' => $chargeItem->name])
                : __(':name is unavailable.', ['name' => $chargeItem->name]);

            Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Fare saved.')]);
        }

        return to_route('settings.transportation.fares.index', $property);
    }
}
