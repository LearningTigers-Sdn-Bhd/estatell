<?php

namespace App\Http\Controllers\Property;

use App\Actions\Property\UpdateTimelineSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdateTimelineSettingsRequest;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;

/**
 * The Timeline choices every staff member shares, saved from the For everyone part of the Timeline settings sheet.
 * The sheet saves on every change, so a success shows no toast. See docs/18-front-desk/03-stay-view.md#timeline-settings.
 */
class TimelineSettingsController extends Controller
{
    public function update(UpdateTimelineSettingsRequest $request, Property $property, UpdateTimelineSettings $updateTimelineSettings): RedirectResponse
    {
        $updateTimelineSettings($request->user(), $property, $request->validated());

        return back();
    }
}
