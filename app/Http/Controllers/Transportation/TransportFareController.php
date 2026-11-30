<?php

namespace App\Http\Controllers\Transportation;

use App\Actions\Boats\SetCharterChargeItem;
use App\Actions\Transportation\CreateTransportFare;
use App\Actions\Transportation\UpdateTransportFare;
use App\Data\Catalogues\ChargeItemTaxData;
use App\Data\Property\CurrencyData;
use App\Data\Transportation\TransportFareAgeGroupData;
use App\Data\Transportation\TransportFareRowData;
use App\Enums\AgeBandPricing;
use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportFareRequest;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\Tax;
use App\Services\Transportation\TransportFares;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Transportation › Fares: the fares of both modes, and the charter charge of a boat property.
 * See docs/24-transportation/07-transportation.md#fares.
 */
class TransportFareController extends Controller
{
    /** An old Boats settings link. */
    public function redirectToIndex(Property $property): RedirectResponse
    {
        return to_route('settings.transportation.fares.index', $property);
    }

    /**
     * Sends every fare of the property, in the charge item order, with its usage. The property's age groups and taxes
     * come once, for the Sheet. The charter charge comes only when the property uses boats.
     */
    public function index(Property $property, TransportFares $fares): Response
    {
        abort_if($property->settings === null, 404);

        $usage = $fares->availableCounts($property);
        $ageGroups = $property->ageGroups()->ordered()->get();
        $usesBoats = Transportation::allows($property, TransportMode::Boat);
        $charterItem = $usesBoats && $property->settings->charter_charge_item_id !== null
            ? ChargeItem::query()->with('transactionCode')->find($property->settings->charter_charge_item_id)
            : null;

        return Inertia::render('settings/transportation/fares', [
            'modes' => Transportation::modeValues($property),
            'fares' => $fares->query($property)
                ->with(['transactionCode.applicableTaxes', 'childPrices'])
                ->orderByDesc('active')
                ->ordered()
                ->get()
                ->map(fn (ChargeItem $chargeItem): TransportFareRowData => TransportFareRowData::fromModel($chargeItem, $usage[$chargeItem->id] ?? ['departures' => 0, 'routes' => 0], $ageGroups, $property->settings->currency))
                ->all(),
            'ageGroups' => $ageGroups
                ->map(fn (PropertyAgeGroup $ageGroup): TransportFareAgeGroupData => TransportFareAgeGroupData::fromModel($ageGroup))
                ->all(),
            'taxes' => $property->taxes()
                ->orderByDesc('enabled')
                ->orderBy('name')
                ->get()
                ->map(fn (Tax $tax): ChargeItemTaxData => ChargeItemTaxData::fromModel($tax))
                ->all(),
            'charter' => $usesBoats ? [
                'chargeItemId' => $property->settings->charter_charge_item_id,
                'options' => $fares->options($property, ChargingUnit::PerItem, $charterItem),
            ] : null,
            'pricings' => AgeBandPricing::options(),
            'units' => array_map(
                fn (ChargingUnit $unit): array => ['value' => $unit->value, 'label' => $unit === ChargingUnit::PerItem ? __('Once per trip') : $unit->label()],
                TransportFares::UNITS,
            ),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    public function store(TransportFareRequest $request, Property $property, CreateTransportFare $createFare): RedirectResponse
    {
        $fare = $createFare($property, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $fare->name])]);

        return to_route('settings.transportation.fares.index', $property);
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

    /** The Charter section of the Fares tab: the charge a Charter boat trip adds. Boat properties only. */
    public function charter(Request $request, Property $property, SetCharterChargeItem $setCharterChargeItem): RedirectResponse
    {
        abort_unless(Transportation::allows($property, TransportMode::Boat), 404);

        $validated = $request->validate(['charge_item_id' => ['nullable', 'integer']]);
        $itemId = isset($validated['charge_item_id']) ? (int) $validated['charge_item_id'] : null;

        if (! $setCharterChargeItem($request->user(), $property, $itemId)) {
            return back()->withErrors(['charge_item_id' => __('Pick an available fare charged once per trip.')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Charter boat charge saved.')]);

        return back();
    }
}
