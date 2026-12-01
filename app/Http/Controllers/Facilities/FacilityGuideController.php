<?php

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\DeleteFacilityGuide;
use App\Actions\Facilities\SaveFacilityGuide;
use App\Data\Facilities\FacilityGuideData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facilities\FacilityGuideRequest;
use App\Models\FacilityGuide;
use App\Models\Property;
use App\Services\Facilities\FacilityCrewUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Activities › Guides: picked for each activity session on the Activities run sheet.
 * See docs/33-facilities/06-guides-and-boats.md#settings.
 */
class FacilityGuideController extends Controller
{
    public function index(Property $property, FacilityCrewUsage $usage): Response
    {
        $upcoming = $usage->upcomingGuideCounts($property);

        return Inertia::render('settings/activities/guides', [
            'guides' => FacilityGuide::query()
                ->where('property_id', $property->id)
                ->orderBy('name')
                ->get()
                ->map(fn (FacilityGuide $item): FacilityGuideData => FacilityGuideData::fromModel($item, $upcoming[$item->id] ?? 0))
                ->all(),
        ]);
    }

    public function store(FacilityGuideRequest $request, Property $property, SaveFacilityGuide $save): RedirectResponse
    {
        $save($request->user(), $property, $request->guideAttributes());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Guide added.')]);

        return back();
    }

    public function update(FacilityGuideRequest $request, Property $property, FacilityGuide $facilityGuide, SaveFacilityGuide $save): RedirectResponse
    {
        $wasActive = $facilityGuide->active;
        $item = $save($request->user(), $property, $request->guideAttributes(), $facilityGuide);

        $message = match (true) {
            $item->active && ! $wasActive => __(':name is available.', ['name' => $item->name]),
            ! $item->active && $wasActive => __(':name is unavailable.', ['name' => $item->name]),
            default => __('Guide saved.'),
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function destroy(Request $request, Property $property, FacilityGuide $facilityGuide, DeleteFacilityGuide $delete): RedirectResponse
    {
        Inertia::flash('toast', $delete($request->user(), $facilityGuide)
            ? ['type' => 'success', 'message' => __(':name deleted.', ['name' => $facilityGuide->name])]
            : ['type' => 'error', 'message' => __(':name is picked for upcoming sessions. Pick someone else first, or turn them off.', ['name' => $facilityGuide->name])]);

        return back();
    }
}
