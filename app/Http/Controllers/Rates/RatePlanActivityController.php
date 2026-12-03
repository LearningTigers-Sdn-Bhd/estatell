<?php

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SaveRatePlanActivities;
use App\Data\Rates\RatePlanActivityData;
use App\Data\Rates\RatePlanActivityFacilityData;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanSwitchData;
use App\Enums\PricingBasis;
use App\Features\Facilities;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\RatePlanActivitiesRequest;
use App\Models\Facility;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanActivity;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

/**
 * The Activities tab of a package plan: the activities the booking form suggests. See
 * docs/09-packages/03-package-activities.md.
 */
class RatePlanActivityController extends Controller
{
    /**
     * Facilities that are off are listed only when the plan already uses them. With the Facilities feature off the
     * page shows why, and lists nothing.
     */
    public function edit(Property $property, RatePlan $ratePlan): Response
    {
        abort_unless($ratePlan->pricing_basis === PricingBasis::Package, 404);

        $enabled = Feature::for($property)->active(Facilities::class);
        $activities = $enabled ? $ratePlan->activities()->get() : collect();

        return Inertia::render('settings/rate-plans/activities', [
            'ratePlan' => RatePlanData::fromModel($ratePlan->load('roomTypes')),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property, $ratePlan),
            'facilitiesEnabled' => $enabled,
            'activities' => $activities->map(fn (RatePlanActivity $activity): RatePlanActivityData => RatePlanActivityData::fromModel($activity))->values(),
            'facilities' => $enabled
                ? Facility::query()->where('property_id', $property->id)
                    ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $activities->pluck('facility_id')))
                    ->with('sessions')
                    ->ordered()->get()
                    ->map(fn (Facility $facility): RatePlanActivityFacilityData => RatePlanActivityFacilityData::fromModel($facility))
                : [],
        ]);
    }

    public function update(RatePlanActivitiesRequest $request, Property $property, RatePlan $ratePlan, SaveRatePlanActivities $saveRatePlanActivities): RedirectResponse
    {
        Inertia::flash('toast', $saveRatePlanActivities($request->user(), $ratePlan, $request->activities())
            ? ['type' => 'success', 'message' => __('Activities saved.')]
            : ['type' => 'error', 'message' => __('The rate plan or activities changed. Reload the page and try again.')]);

        return to_route('settings.rate-plans.activities.edit', ['property' => $property, 'ratePlan' => $ratePlan]);
    }
}
