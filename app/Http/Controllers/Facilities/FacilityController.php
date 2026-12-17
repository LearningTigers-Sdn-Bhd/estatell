<?php

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\ChangeFacilityKind;
use App\Actions\Facilities\CreateFacility;
use App\Actions\Facilities\ReorderFacilities;
use App\Actions\Facilities\UpdateFacility;
use App\Data\Catalogues\ChargeItemTaxData;
use App\Data\Facilities\FacilityData;
use App\Data\Property\CurrencyData;
use App\Enums\FacilityBookedBy;
use App\Enums\FacilityKind;
use App\Enums\FacilityRateBasis;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facilities\ChangeFacilityKindRequest;
use App\Http\Requests\Facilities\FacilityRequest;
use App\Http\Requests\Facilities\ReorderFacilitiesRequest;
use App\Models\Facility;
use App\Models\Property;
use App\Models\Tax;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Facilities and Settings › Activities: the halls, equipment and activities staff can book. Both pages use
 * these methods; the route's `kind` default says which kind the page lists, and a facility of the other kind is a 404.
 * See docs/33-facilities/02-facility-settings.md and docs/33-facilities/07-activities.md#settings--activities.
 */
class FacilityController extends Controller
{
    public function index(Property $property, FacilityKind $kind): Response
    {
        abort_if($property->settings === null, 404);

        return Inertia::render('settings/facilities/index', [
            'kind' => $kind,
            'facilities' => $property->facilities()
                ->where('kind', $kind)
                ->with(['chargeItem.transactionCode.applicableTaxes', 'sessions' => fn ($query) => $query->ordered()])
                ->withCount('sessions')
                ->orderByDesc('active')
                ->ordered()
                ->get()
                ->map(fn (Facility $facility): FacilityData => FacilityData::fromModel($facility))
                ->all(),
            'bookedByOptions' => FacilityBookedBy::options(),
            'rateBases' => FacilityRateBasis::optionsByBookedBy(),
            'currency' => CurrencyData::forProperty($property),
            'hasLandTransfers' => Transportation::allows($property, TransportMode::Road),
        ]);
    }

    /**
     * The facility page's Details tab: every field of the facility, its taxes, and a summary beside them.
     */
    public function show(Property $property, Facility $facility, FacilityKind $kind): Response
    {
        abort_if($property->settings === null || $facility->kind !== $kind, 404);

        return Inertia::render('settings/facilities/show', [
            'facility' => FacilityData::fromModel($facility->load(['chargeItem.transactionCode.applicableTaxes', 'chargeItem.transactionCode.versions.changedBy', 'sessions' => fn ($query) => $query->ordered()])->loadCount('sessions')),
            'bookedByOptions' => FacilityBookedBy::options(),
            'rateBases' => FacilityRateBasis::optionsByBookedBy(),
            'taxes' => $property->taxes()
                ->orderByDesc('enabled')
                ->orderBy('name')
                ->get()
                ->map(fn (Tax $tax): ChargeItemTaxData => ChargeItemTaxData::fromModel($tax))
                ->all(),
            'currency' => CurrencyData::forProperty($property),
            'hasLandTransfers' => Transportation::allows($property, TransportMode::Road),
        ]);
    }

    /**
     * A new facility opens on its own page, where staff add taxes and sessions. It takes the kind of the page it was added on.
     */
    public function store(FacilityRequest $request, Property $property, CreateFacility $createFacility, FacilityKind $kind): RedirectResponse
    {
        $facility = $createFacility($property, $request->user(), [...$request->facilityAttributes(), 'kind' => $kind->value]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $kind === FacilityKind::Activity ? __('Activity added.') : __('Facility added.')]);

        return to_route($kind->settingsRouteName().'.show', [$property, $facility]);
    }

    /**
     * The Available switches send the full row with a new `active`, so the toast names the change. Saves go back to
     * the page they came from: the list or the Details tab.
     */
    public function update(FacilityRequest $request, Property $property, Facility $facility, UpdateFacility $updateFacility, FacilityKind $kind): RedirectResponse
    {
        abort_if($facility->kind !== $kind, 404);

        $wasActive = $facility->active;

        $saved = $updateFacility($request->user(), $facility, $request->facilityAttributes());

        if ($saved === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Cancel or move its upcoming bookings first, then change Booked by.')]);

            return back();
        }

        $facility = $saved;

        $message = match (true) {
            $facility->active && ! $wasActive => __(':name is on.', ['name' => $facility->name]),
            ! $facility->active && $wasActive => __(':name is off.', ['name' => $facility->name]),
            $kind === FacilityKind::Activity => __('Activity saved.'),
            default => __('Facility saved.'),
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /**
     * The ⋯ menu's Move to Activities or Move to Facilities. The page then opens under its new settings page.
     */
    public function changeKind(ChangeFacilityKindRequest $request, Property $property, Facility $facility, ChangeFacilityKind $changeFacilityKind, FacilityKind $kind): RedirectResponse
    {
        abort_if($facility->kind !== $kind, 404);

        $newKind = $request->kind();

        if (! $changeFacilityKind($request->user(), $facility, $newKind)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Cancel or move its bookings first.')]);

            return back();
        }

        $message = $newKind === FacilityKind::Activity
            ? __(':name moved to Activities.', ['name' => $facility->name])
            : __(':name moved to Facilities.', ['name' => $facility->name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route($newKind->settingsRouteName().'.show', [$property, $facility]);
    }

    public function reorder(ReorderFacilitiesRequest $request, Property $property, ReorderFacilities $reorderFacilities, FacilityKind $kind): RedirectResponse
    {
        if (! $reorderFacilities($property, $request->user(), $kind, $request->orderedIds())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $kind === FacilityKind::Activity ? __('The activities changed. Reload the page and try again.') : __('The facilities changed. Reload the page and try again.')]);
        }

        return to_route($kind->settingsRouteName().'.index', $property);
    }
}
