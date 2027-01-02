<?php

namespace App\Http\Controllers\ExtraBeds;

use App\Actions\ExtraBeds\CreateExtraBed;
use App\Actions\ExtraBeds\UpdateExtraBed;
use App\Data\Catalogues\ChargeItemTaxData;
use App\Data\ExtraBeds\ExtraBedData;
use App\Data\Property\CurrencyData;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExtraBeds\ExtraBedRequest;
use App\Models\ExtraBed;
use App\Models\Property;
use App\Models\Tax;
use App\Services\ExtraBeds\ExtraBedAvailability;
use App\Services\ExtraBeds\ExtraBedToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Products › Extra beds: the types of extra beds a property owns, how many, and their price per night.
 * See docs/39-extra-beds/01-overview.md#setup.
 */
class ExtraBedController extends Controller
{
    public function index(Property $property, ExtraBedAvailability $availability, ExtraBedToday $extraBedToday): Response
    {
        abort_if($property->settings === null, 404);

        $today = $extraBedToday->date($property);
        $types = $property->extraBeds()->with('chargeItem.transactionCode.applicableTaxes')->orderByDesc('active')->ordered()->get();
        $assigned = $availability->assigned(array_values(array_map(intval(...), $types->modelKeys())), $today, $today->addDay());

        return Inertia::render('settings/extra-beds/index', [
            'extraBeds' => array_values($types->map(fn (ExtraBed $type): ExtraBedData => ExtraBedData::fromModel($type, $assigned[$type->id][$today->toDateString()]))->all()),
            'taxes' => $property->taxes()
                ->orderByDesc('enabled')
                ->orderBy('name')
                ->get()
                ->map(fn (Tax $tax): ChargeItemTaxData => ChargeItemTaxData::fromModel($tax))
                ->all(),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    public function store(ExtraBedRequest $request, Property $property, CreateExtraBed $createExtraBed): RedirectResponse
    {
        $extraBed = $createExtraBed($property, $request->user(), $request->extraBedAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $extraBed->name])]);

        return to_route('settings.extra-beds.index', $property);
    }

    public function update(ExtraBedRequest $request, Property $property, ExtraBed $extraBed, UpdateExtraBed $updateExtraBed): RedirectResponse
    {
        $over = $updateExtraBed($request->user(), $extraBed, $request->extraBedAttributes());

        if ($over !== null) {
            throw ValidationException::withMessages(['quantity' => __(':count are assigned on the night of :date. Free some first.', [
                'count' => $over['assigned'],
                'date' => CarbonImmutable::parse($over['date'])->format('d M Y'),
            ])]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name saved.', ['name' => $request->extraBedAttributes()['name']])]);

        return to_route('settings.extra-beds.index', $property);
    }
}
