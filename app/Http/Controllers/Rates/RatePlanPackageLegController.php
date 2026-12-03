<?php

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SaveRatePlanPackageLegs;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanPackageLegData;
use App\Data\Rates\RatePlanSwitchData;
use App\Enums\PricingBasis;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\RatePlanPackageLegsRequest;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Services\Packages\PackageLodgeOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Itinerary tab of a package plan: its stays across lodges and third-party hotels. See
 * docs/09-packages/04-cross-property-packages.md#settings.
 */
class RatePlanPackageLegController extends Controller
{
    public function edit(Request $request, Property $property, RatePlan $ratePlan, PackageLodgeOptions $lodges): Response
    {
        abort_unless($ratePlan->pricing_basis === PricingBasis::Package, 404);

        return Inertia::render('settings/rate-plans/itinerary', [
            'ratePlan' => RatePlanData::fromModel($ratePlan->load('roomTypes')),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property, $ratePlan),
            'legs' => $ratePlan->packageLegs()->get()->map(fn (RatePlanPackageLeg $leg): RatePlanPackageLegData => RatePlanPackageLegData::fromModel($leg))->values(),
            'lodges' => $lodges->forUser($request->user(), $property),
        ]);
    }

    public function update(RatePlanPackageLegsRequest $request, Property $property, RatePlan $ratePlan, SaveRatePlanPackageLegs $saveRatePlanPackageLegs): RedirectResponse
    {
        Inertia::flash('toast', $saveRatePlanPackageLegs($request->user(), $ratePlan, $request->legs())
            ? ['type' => 'success', 'message' => __('Itinerary saved.')]
            : ['type' => 'error', 'message' => __('Check the itinerary: one stay at this lodge, each partner lodge once with a complimentary plan, and a name for each hotel.')]);

        return to_route('settings.rate-plans.itinerary.edit', ['property' => $property, 'ratePlan' => $ratePlan]);
    }
}
