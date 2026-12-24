<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Rates\DeleteMarketCalendar;
use App\Actions\Rates\DeleteMarketDate;
use App\Actions\Rates\SaveMarketCalendar;
use App\Actions\Rates\SaveMarketDate;
use App\Actions\Rates\SyncHolidayCalendars;
use App\Data\Rates\MarketHistoryRowData;
use App\Enums\HolidaySource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\MarketCalendarRequest;
use App\Http\Requests\Rates\MarketDateRequest;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Services\Rates\MarketCalendarHistory;
use App\Services\Rates\MarketDateDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * The shared holidays and events, which every property sees. See docs/08-rates/05-market-calendar.md.
 */
class MarketCalendarController extends Controller
{
    /**
     * The shared calendars, and the dates of one year. The calendars and dates of a property are not shown here.
     */
    public function index(Request $request, MarketDateDirectory $marketDates): Response
    {
        return Inertia::render('admin/market-calendar/index', $marketDates->props($request));
    }

    /**
     * Who added, changed or deleted calendars and dates, also those of the properties.
     */
    public function history(Request $request, MarketCalendarHistory $history): Response
    {
        $filters = [
            'search' => $request->string('filter.search')->trim()->toString(),
            'kept_by' => $request->string('filter.kept_by')->toString(),
        ];

        return Inertia::render('admin/market-calendar/history', [
            'entries' => MarketHistoryRowData::collect($history->paginate($filters['search'], $filters['kept_by']), PaginatedDataCollection::class),
            'filters' => $filters,
        ]);
    }

    /**
     * Reads the holiday feeds now, instead of waiting for the daily sync.
     */
    public function sync(SyncHolidayCalendars $syncHolidayCalendars): RedirectResponse
    {
        $saved = $syncHolidayCalendars();

        Inertia::flash('toast', match (true) {
            $saved === 0 => ['type' => 'error', 'message' => __('The holidays could not be updated. The saved dates stay. Try again later.')],
            // Each feed is read for this year and the next.
            $saved < count(HolidaySource::cases()) * 2 => ['type' => 'warning', 'message' => __('Some holidays could not be updated. Their saved dates stay.')],
            default => ['type' => 'success', 'message' => __('Holidays updated.')],
        });

        return back();
    }

    public function storeCalendar(MarketCalendarRequest $request, SaveMarketCalendar $saveMarketCalendar): RedirectResponse
    {
        $calendar = $saveMarketCalendar($request->user(), null, null, $request->string('name')->toString(), $request->boolean('reminds_hotels'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $calendar->name])]);

        return back();
    }

    public function updateCalendar(MarketCalendarRequest $request, MarketCalendar $marketCalendar, SaveMarketCalendar $saveMarketCalendar): RedirectResponse
    {
        abort_if($marketCalendar->property_id !== null, 404);

        $saveMarketCalendar($request->user(), null, $marketCalendar, $request->string('name')->toString(), $request->boolean('reminds_hotels'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Calendar saved.')]);

        return back();
    }

    public function destroyCalendar(Request $request, MarketCalendar $marketCalendar, DeleteMarketCalendar $deleteMarketCalendar): RedirectResponse
    {
        abort_if($marketCalendar->property_id !== null, 404);

        Inertia::flash('toast', $deleteMarketCalendar($request->user(), $marketCalendar)
            ? ['type' => 'success', 'message' => __(':name deleted.', ['name' => $marketCalendar->name])]
            : ['type' => 'error', 'message' => __('This calendar cannot be deleted.')]);

        return back();
    }

    public function storeDate(MarketDateRequest $request, SaveMarketDate $saveMarketDate): RedirectResponse
    {
        Inertia::flash('toast', $saveMarketDate($request->user(), null, null, $request->calendar(), $request->dateAttributes(), $request->states())
            ? ['type' => 'success', 'message' => __(':name added.', ['name' => $request->string('name')->toString()])]
            : $this->syncedToast());

        return back();
    }

    public function updateDate(MarketDateRequest $request, MarketDate $marketDate, SaveMarketDate $saveMarketDate): RedirectResponse
    {
        abort_if($marketDate->property_id !== null, 404);

        Inertia::flash('toast', $saveMarketDate($request->user(), null, $marketDate, $request->calendar(), $request->dateAttributes(), $request->states())
            ? ['type' => 'success', 'message' => __('Date saved.')]
            : $this->syncedToast());

        return back();
    }

    public function destroyDate(Request $request, MarketDate $marketDate, DeleteMarketDate $deleteMarketDate): RedirectResponse
    {
        abort_if($marketDate->property_id !== null, 404);

        Inertia::flash('toast', $deleteMarketDate($request->user(), $marketDate)
            ? ['type' => 'success', 'message' => __(':name deleted.', ['name' => $marketDate->name])]
            : $this->syncedToast());

        return back();
    }

    /**
     * @return array{type: string, message: string}
     */
    private function syncedToast(): array
    {
        return ['type' => 'error', 'message' => __('This calendar is filled automatically, so it cannot be changed here.')];
    }
}
