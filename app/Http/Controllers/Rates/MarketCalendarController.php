<?php

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\DeleteMarketCalendar;
use App\Actions\Rates\DeleteMarketDate;
use App\Actions\Rates\SaveMarketCalendar;
use App\Actions\Rates\SaveMarketDate;
use App\Actions\Rates\ShowMarketCalendar;
use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\MarketCalendarRequest;
use App\Http\Requests\Rates\MarketDateRequest;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\Property;
use App\Services\Property\MalaysianStates;
use App\Services\Rates\MarketDateDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The holidays and events of a property: the shared ones, and the calendars it keeps itself. Scoped bindings find only
 * its own, so what Estatell shares cannot be changed here. See docs/08-rates/05-market-calendar.md.
 */
class MarketCalendarController extends Controller
{
    public function index(Request $request, Property $property, MarketDateDirectory $marketDates): Response
    {
        $state = in_array($property->state_code, MalaysianStates::names(), true) ? $property->state_code : null;

        return Inertia::render('rates/market-calendar', [
            ...$marketDates->props($request, $property),
            'canManage' => $request->user()->can(PermissionEnum::RatesManage->value),
            'hotelState' => $state,
            // Only the Malaysian feeds go by state, so a property in another country is not asked for one.
            'needsState' => $state === null && in_array($property->country_code, [null, 'MY'], true),
            'canSetState' => $request->user()->can(PermissionEnum::SettingsManage->value),
        ]);
    }

    public function storeCalendar(MarketCalendarRequest $request, Property $property, SaveMarketCalendar $saveMarketCalendar): RedirectResponse
    {
        $calendar = $saveMarketCalendar($request->user(), $property, null, $request->string('name')->toString(), remindsHotels: false);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $calendar->name])]);

        return back();
    }

    public function updateCalendar(MarketCalendarRequest $request, Property $property, MarketCalendar $marketCalendar, SaveMarketCalendar $saveMarketCalendar): RedirectResponse
    {
        $saveMarketCalendar($request->user(), $property, $marketCalendar, $request->string('name')->toString(), remindsHotels: false);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Calendar saved.')]);

        return back();
    }

    public function destroyCalendar(Request $request, Property $property, MarketCalendar $marketCalendar, DeleteMarketCalendar $deleteMarketCalendar): RedirectResponse
    {
        $deleteMarketCalendar($request->user(), $marketCalendar);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $marketCalendar->name])]);

        return back();
    }

    /**
     * Show a shared calendar on the rate calendar of the property, or hide it.
     */
    public function showCalendar(Request $request, Property $property, MarketCalendar $marketCalendar, ShowMarketCalendar $showMarketCalendar): RedirectResponse
    {
        abort_if($marketCalendar->property_id !== null, 404);
        $shown = (bool) $request->validate(['shown' => ['required', 'boolean']])['shown'];

        $showMarketCalendar($request->user(), $property, $marketCalendar, $shown);

        Inertia::flash('toast', ['type' => 'success', 'message' => $shown
            ? __(':name is on your rate calendar.', ['name' => $marketCalendar->name])
            : __(':name is hidden from your rate calendar.', ['name' => $marketCalendar->name])]);

        return back();
    }

    public function storeDate(MarketDateRequest $request, Property $property, SaveMarketDate $saveMarketDate): RedirectResponse
    {
        $saveMarketDate($request->user(), $property, null, $request->calendar(), $request->dateAttributes(), $request->states());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $request->string('name')->toString()])]);

        return back();
    }

    public function updateDate(MarketDateRequest $request, Property $property, MarketDate $marketDate, SaveMarketDate $saveMarketDate): RedirectResponse
    {
        $saveMarketDate($request->user(), $property, $marketDate, $request->calendar(), $request->dateAttributes(), $request->states());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Date saved.')]);

        return back();
    }

    public function destroyDate(Request $request, Property $property, MarketDate $marketDate, DeleteMarketDate $deleteMarketDate): RedirectResponse
    {
        $deleteMarketDate($request->user(), $marketDate);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $marketDate->name])]);

        return back();
    }
}
