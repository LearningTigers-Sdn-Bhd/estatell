<?php

namespace App\Http\Controllers\FrontDesk;

use App\Data\Property\CurrencyData;
use App\Data\Shared\BadgeData;
use App\Data\StayView\StayFolioData;
use App\Data\StayView\TimelineSettingsData;
use App\Enums\HousekeepingStatus;
use App\Enums\OccupancyPosition;
use App\Enums\PermissionEnum;
use App\Enums\RoomBlockReason;
use App\Enums\RoomDayState;
use App\Enums\StayViewGrouping;
use App\Enums\TimelineOccupancyRows;
use App\Features\Facilities;
use App\Http\Controllers\Controller;
use App\Http\Requests\FrontDesk\StayViewRoomsRequest;
use App\Http\Requests\FrontDesk\StayViewTimelineRequest;
use App\Http\Requests\Rooms\RoomBlockRequest;
use App\Models\Facility;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Channels\ChannelAriWindow;
use App\Services\Facilities\FacilityDayBookings;
use App\Services\Facilities\FacilityTimeline;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Packages\TourOptions;
use App\Services\Packages\TripLodges;
use App\Services\Property\PropertyToday;
use App\Services\StayView\StayFolioPeek;
use App\Services\StayView\StayViewQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

class StayViewController extends Controller
{
    /**
     * The Timeline View: a window of nights, 14 days from today by default and 30 at most. Rooms, rates and filter
     * options are bounded lists the page filters in the browser. Only a change of window asks the server again. With
     * the Facilities feature on, the facility rows and their day cells come too; otherwise `facilities` is null.
     */
    public function timeline(StayViewTimelineRequest $request, Property $property, PropertyToday $propertyToday, StayViewQuery $query, FacilityTimeline $facilities, ChannelAriWindow $channelAriWindow, TourOptions $tours, TripLodges $tripLodges): Response
    {
        [$from, $to] = $request->window($propertyToday->date($property));
        $window = $query->window($property, $from, $to);
        $hasFacilities = Feature::for($property)->active(Facilities::class);
        $canEditRates = $request->user()->can(PermissionEnum::RatesManage->value);

        return Inertia::render('front-desk/timeline', [
            'window' => $window,
            'rooms' => $query->rows($property, $from),
            'stays' => $query->stays($property, $from, $to),
            'dayUses' => $query->dayUses($property, $from, $to),
            'blocks' => $query->blocks($property, $from, $to, withNotes: $request->user()->can(PermissionEnum::RoomsBlock->value)),
            'rates' => $query->rates($property, $from, $to),
            'facilities' => $hasFacilities ? $facilities->rows($property, $from, $to) : null,
            'facilityCells' => $hasFacilities ? $facilities->cells($property, $from, $to) : [],
            'filters' => $request->filters(),
            'groupingOptions' => StayViewGrouping::options(),
            'statusOptions' => HousekeepingStatus::options(),
            'weekendDays' => $property->settings->weekend_nights->isoWeekdays(),
            'currency' => CurrencyData::forProperty($property),
            'canViewReservations' => $request->user()->can(PermissionEnum::ReservationsView->value),
            'canViewEvents' => $hasFacilities && $request->user()->can(PermissionEnum::EventsView->value),
            'canBookFacility' => $hasFacilities && $request->user()->can(PermissionEnum::FacilitiesBook->value),
            'canManageEvents' => $hasFacilities && $request->user()->can(PermissionEnum::EventsManage->value),
            // A walk-in booking makes a non-room reservation and a guest.
            'canBookWalkIn' => $hasFacilities && $request->user()->can(PermissionEnum::EventsManage->value) && $request->user()->can(PermissionEnum::GuestsManage->value),
            // The facilities with a day tour: the Book flow offers Day tour when it can book one of them.
            'tourFacilityIds' => $hasFacilities && $request->user()->can(PermissionEnum::FacilitiesBook->value) ? $tours->facilityIds($property) : [],
            'canManageReservations' => $request->user()->can(PermissionEnum::ReservationsManage->value),
            'offersTrips' => $tripLodges->offersTrips($property),
            'canOverrideRestrictions' => $request->user()->can(PermissionEnum::RatesOverrideRestrictions->value),
            'canWaiveFees' => $request->user()->can(PermissionEnum::FrontDeskWaiveFees->value),
            'canBlockRooms' => $request->user()->can(PermissionEnum::RoomsBlock->value),
            'canEditRates' => $canEditRates,
            'ratesReachChannels' => $canEditRates && $channelAriWindow->isOnChannelManager($property),
            'canViewReports' => $request->user()->can(PermissionEnum::ReportsView->value),
            'canViewSessionGuests' => $hasFacilities && $request->user()->can('viewSessionGuests'),
            'blockReasons' => RoomBlockReason::options(),
            'maxBlockNights' => RoomBlockRequest::MAX_NIGHTS,
            'timelineSettings' => TimelineSettingsData::fromSetting($property->timelineSetting),
            'occupancyPositionOptions' => OccupancyPosition::options(),
            'occupancyRowsOptions' => TimelineOccupancyRows::options(),
            'canManageTimelineSettings' => $request->user()->can(PermissionEnum::SettingsManage->value),
        ]);
    }

    /**
     * The Room View: one card for each room or bed on one date, the business date by default. It reads the Timeline's
     * data for that date and leaves out the rates. The stays start a night earlier, because a guest who leaves on the
     * date holds no night on it, and the card still shows the departure. The cards and the day summary are derived in
     * the browser.
     */
    public function rooms(StayViewRoomsRequest $request, Property $property, PropertyToday $propertyToday, CurrentBusinessDate $businessDate, HousekeepingDate $housekeepingDate, StayViewQuery $query): Response
    {
        $date = $request->onDate($businessDate->date($property) ?? $propertyToday->date($property));

        return Inertia::render('front-desk/rooms', [
            'window' => $query->window($property, $date, $date),
            'rooms' => $query->rows($property, $date),
            'stays' => $query->stays($property, $date->subDay(), $date),
            'blocks' => $query->blocks($property, $date, $date),
            'filters' => $request->filters(),
            'groupingOptions' => StayViewGrouping::options(),
            'statusOptions' => HousekeepingStatus::options(),
            'showOptions' => RoomDayState::options(),
            'stateBadges' => array_map(BadgeData::fromRoomDayState(...), RoomDayState::cases()),
            'currency' => CurrencyData::forProperty($property),
            'canViewReservations' => $request->user()->can(PermissionEnum::ReservationsView->value),
            'canManageReservations' => $request->user()->can(PermissionEnum::ReservationsManage->value),
            'canBlockRooms' => $request->user()->can(PermissionEnum::RoomsBlock->value),
            'blockReasons' => RoomBlockReason::options(),
            'maxBlockNights' => RoomBlockRequest::MAX_NIGHTS,
            'canUpdateHousekeeping' => $request->user()->can(PermissionEnum::HousekeepingUpdate->value),
            'housekeepingDate' => $housekeepingDate->for($property)->toDateString(),
        ]);
    }

    /**
     * The room total, paid amount and balance of a reservation, loaded when the peek sheet opens. The route needs
     * `reservations.view`, because the figures are folio data.
     */
    public function folio(Property $property, Reservation $reservation, StayFolioPeek $peek): StayFolioData
    {
        return $peek->for($property, $reservation);
    }

    /**
     * The bookings of one activity or facility on one date, one table for each activity session, loaded when the
     * Timeline's day Sheet opens. The `facilities` middleware returns 404 when the feature is off.
     */
    public function facilityDay(Property $property, Facility $facility, string $date, FacilityDayBookings $bookings): JsonResponse
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        abort_unless($day instanceof CarbonImmutable && $day->toDateString() === $date, 404);

        return response()->json($bookings->for($facility, $day));
    }
}
