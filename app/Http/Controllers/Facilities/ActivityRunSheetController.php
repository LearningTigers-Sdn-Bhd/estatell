<?php

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\AssignFacilitySlotCrew;
use App\Data\Facilities\ActivitySessionData;
use App\Data\Facilities\FacilityBoatData;
use App\Data\Facilities\FacilityFilterOptionData;
use App\Data\Facilities\FacilityGuideData;
use App\Data\Property\CurrencyData;
use App\Enums\FacilityKind;
use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facilities\AssignFacilitySlotCrewRequest;
use App\Models\Facility;
use App\Models\FacilityBoat;
use App\Models\FacilityGuide;
use App\Models\Property;
use App\Services\Facilities\ActivityRunSheet;
use App\Services\Facilities\ActivitySessionBookings;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Packages\TourOptions;
use App\Services\Property\PrintedPdf;
use App\Services\Property\PropertyToday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The Activity Calendar: every activity session of the week (Monday to Sunday) that holds `?date=`, with its places
 * taken and its guide and boat. The page shows them as the Week view, or as the Day view of `date` with `?view=day`;
 * both views of a week use the same data, so switching between them, or between its days, makes no request.
 * See docs/33-facilities/07-activities.md#activity-calendar.
 */
class ActivityRunSheetController extends Controller
{
    /**
     * `?session=` opens the Session Sheet: its `session` prop is filled only while the key is in the URL, so the page
     * loads without guest data, and a booking that redirects back keeps the Sheet up to date. Without
     * `viewSessionGuests` it stays null and the page offers no Sheet.
     */
    public function index(Request $request, Property $property, ActivityRunSheet $runSheet, ActivitySessionBookings $sessionBookings, CurrentBusinessDate $businessDate, PropertyToday $today, TourOptions $tours): Response
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', Rule::in(['day', 'week'])],
            'session' => ['nullable', 'string', 'max:40'],
        ]);
        $businessDay = $businessDate->date($property) ?? $today->date($property);
        $date = isset($validated['date']) ? CarbonImmutable::createFromFormat('Y-m-d', $validated['date'])->startOfDay() : $businessDay;
        $from = $date->startOfWeek(CarbonInterface::MONDAY);
        $to = $from->addDays(6);
        $canViewSessionGuests = $request->user()->can('viewSessionGuests');

        return Inertia::render('activities/index', [
            'date' => $date->toDateString(),
            'view' => $validated['view'] ?? 'week',
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => $businessDay->toDateString(),
            // ISO weekdays whose nights are weekend nights: the Week view shades them like the Timeline.
            'weekendDays' => $property->settings->weekend_nights->isoWeekdays(),
            'slots' => $runSheet->slots($property, $from, $to),
            // Every activity in settings order, for the calendar's activity picker (also those with no session).
            'activities' => Facility::query()
                ->where('property_id', $property->id)
                ->where('kind', FacilityKind::Activity)
                ->with(['sessions' => fn ($query) => $query->orderBy('starts_at')])
                ->ordered()
                ->get()
                ->map(fn (Facility $activity): FacilityFilterOptionData => FacilityFilterOptionData::fromModel($activity))
                ->values()
                ->all(),
            'canAssign' => $request->user()->can(PermissionEnum::FacilitiesBook->value),
            'canViewList' => $request->user()->can(PermissionEnum::ReportsView->value),
            'canViewReservations' => $request->user()->can(PermissionEnum::ReservationsView->value),
            'canViewEvents' => $request->user()->can(PermissionEnum::EventsView->value),
            'canManageEvents' => $request->user()->can(PermissionEnum::EventsManage->value),
            // A walk-in booking makes a non-room reservation and a guest.
            'canBookWalkIn' => $request->user()->can(PermissionEnum::EventsManage->value) && $request->user()->can(PermissionEnum::GuestsManage->value),
            // The facilities with a day tour: the Book flow offers Day tour when it can book one of them.
            'tourFacilityIds' => $request->user()->can(PermissionEnum::FacilitiesBook->value) ? $tours->facilityIds($property) : [],
            'canViewSessionGuests' => $canViewSessionGuests,
            'currency' => CurrencyData::forProperty($property),
            'sessionKey' => $validated['session'] ?? null,
            'session' => fn (): ?ActivitySessionData => $canViewSessionGuests && isset($validated['session']) ? $sessionBookings->forKey($property, $validated['session']) : null,
            // Deleted guides and boats are off, so the pick lists skip them, but past sessions still name them.
            'guides' => FacilityGuide::query()
                ->withTrashed()
                ->where('property_id', $property->id)
                ->orderBy('name')
                ->get()
                ->map(fn (FacilityGuide $guide): FacilityGuideData => FacilityGuideData::fromModel($guide))
                ->all(),
            'boats' => FacilityBoat::query()
                ->withTrashed()
                ->where('property_id', $property->id)
                ->orderBy('name')
                ->get()
                ->map(fn (FacilityBoat $boat): FacilityBoatData => FacilityBoatData::fromModel($boat))
                ->all(),
        ]);
    }

    /**
     * The Session Sheet's Print: the session's bookings with the Sheet's columns, on one landscape page. A key that is no
     * session is a 404. See docs/33-facilities/07-activities.md#session-sheet.
     */
    public function sessionPdf(Request $request, Property $property, ActivitySessionBookings $sessionBookings, PrintedPdf $printedPdf): HttpResponse
    {
        $validated = $request->validate(['session' => ['required', 'string', 'max:40']]);
        $session = $sessionBookings->forKey($property, $validated['session']) ?? abort(404);

        return $printedPdf
            ->make($property, 'pdf.activity-session', [...$sessionBookings->printHeading($property, $session), 'session' => $session], 'landscape')
            ->stream(Str::slug($session->slot->facility.' '.$session->slot->date.' '.$session->slot->startsAt).'.pdf');
    }

    public function assign(AssignFacilitySlotCrewRequest $request, Property $property, Facility $facility, AssignFacilitySlotCrew $assign): RedirectResponse
    {
        $refusal = $assign(
            $request->user(),
            $facility,
            $request->slotDate(),
            (string) $request->validated('starts_at'),
            (string) $request->validated('ends_at'),
            $request->guideId(),
            $request->boatmanId(),
            $request->boatId(),
        );

        if ($refusal !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => match ($refusal) {
                AssignFacilitySlotCrew::REFUSAL_GUIDE_NOT_FOUND => __('That guide is not available. Pick another.'),
                AssignFacilitySlotCrew::REFUSAL_BOATMAN_NOT_FOUND => __('That boatman is not available. Pick another.'),
                AssignFacilitySlotCrew::REFUSAL_BOAT_NOT_FOUND => __('That boat is not available. Pick another.'),
                default => __('This session is no longer on the run sheet. Reload the page.'),
            }]);
        }

        return back();
    }
}
