<?php

namespace App\Services\Facilities;

use App\Data\Facilities\ActivitySlotData;
use App\Enums\FacilityBookingStatus;
use App\Enums\FacilityKind;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilitySession;
use App\Models\FacilitySlotCrew;
use App\Models\Property;
use Carbon\CarbonImmutable;

/**
 * The activity sessions from one date to another (the Activity Calendar's Day and Week views): every session of the
 * property's available activities on each date, and every other time a Tentative or Confirmed booking of an activity
 * takes, by date, facility order and start time. Each slot carries the places booked, its guide and boat, and whether
 * the activity needs them. Three queries for any number of dates and slots.
 * See docs/33-facilities/07-activities.md#activity-calendar.
 */
class ActivityRunSheet
{
    /**
     * @return list<ActivitySlotData>
     */
    public function slots(Property $property, CarbonImmutable $from, ?CarbonImmutable $to = null): array
    {
        $to ??= $from;
        $facilities = Facility::query()
            ->where('property_id', $property->id)
            ->where('kind', FacilityKind::Activity)
            ->with(['sessions' => fn ($query) => $query->orderBy('starts_at')])
            ->ordered()
            ->get();
        $bookings = FacilityBooking::query()
            ->whereIn('facility_id', $facilities->modelKeys())
            ->whereBetween('booking_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('status', [FacilityBookingStatus::Tentative, FacilityBookingStatus::Confirmed])
            ->get(['facility_id', 'booking_date', 'starts_at', 'ends_at', 'quantity']);
        $bookingsByDay = [];

        foreach ($bookings as $booking) {
            $bookingsByDay[$booking->booking_date->toDateString().'|'.$booking->facility_id][] = $booking;
        }

        $crews = $this->crews($property, $from, $to);

        $slots = [];

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $day = $date->toDateString();

            foreach ($facilities as $facility) {
                foreach ($this->times($facility, $bookingsByDay[$day.'|'.$facility->id] ?? []) as $key => $time) {
                    $crew = $crews[$day.'|'.$facility->id.'|'.$key] ?? null;
                    $slots[] = new ActivitySlotData(
                        facilityId: $facility->id,
                        facility: $facility->name,
                        date: $day,
                        startsAt: substr($time['starts'], 0, 5),
                        endsAt: substr($time['ends'], 0, 5),
                        booked: $time['booked'],
                        bookings: $time['bookings'],
                        capacity: $facility->capacity,
                        unit: $facility->booked_by->unit($facility->capacity),
                        bookedBy: $facility->booked_by,
                        isSession: $time['session'],
                        needsGuide: $facility->needs_guide,
                        needsBoat: $facility->needs_boat,
                        guideId: $crew?->facility_guide_id,
                        boatmanId: $crew?->facility_boatman_id,
                        boatId: $crew?->facility_boat_id,
                        boatSeats: $crew?->boat?->seats,
                    );
                }
            }
        }

        return $slots;
    }

    /**
     * The times of one activity on one date: its sessions while it is available, then the other times its bookings
     * take, in time order, keyed `{starts_at}|{ends_at}`.
     *
     * @param  list<FacilityBooking>  $bookings  The activity's live bookings of the date.
     * @return array<string, array{starts: string, ends: string, booked: int, bookings: int, session: bool}>
     */
    private function times(Facility $facility, array $bookings): array
    {
        $times = [];

        if ($facility->active) {
            foreach ($facility->sessions as $session) {
                /** @var FacilitySession $session */
                $times[$session->starts_at.'|'.$session->ends_at] = ['starts' => $session->starts_at, 'ends' => $session->ends_at, 'booked' => 0, 'bookings' => 0, 'session' => true];
            }
        }

        foreach ($bookings as $booking) {
            $key = $booking->starts_at.'|'.$booking->ends_at;
            $time = $times[$key] ?? ['starts' => $booking->starts_at, 'ends' => $booking->ends_at, 'booked' => 0, 'bookings' => 0, 'session' => false];
            $times[$key] = [...$time, 'booked' => $time['booked'] + $booking->quantity, 'bookings' => $time['bookings'] + 1];
        }

        uasort($times, fn (array $a, array $b): int => [$a['starts'], $a['ends']] <=> [$b['starts'], $b['ends']]);

        return $times;
    }

    /**
     * The guide and boat of every slot from `$date` to `$until` (default the same date), keyed
     * `{Y-m-d}|{facility id}|{starts_at}|{ends_at}` with `H:i:s` times. The Facility bookings report names them in its
     * section headings.
     *
     * @return array<string, FacilitySlotCrew>
     */
    public function crews(Property $property, CarbonImmutable $date, ?CarbonImmutable $until = null): array
    {
        return FacilitySlotCrew::query()
            ->where('property_id', $property->id)
            ->whereBetween('slot_date', [$date->toDateString(), ($until ?? $date)->toDateString()])
            ->with(['guide', 'boatman', 'boat'])
            ->get()
            ->keyBy(fn (FacilitySlotCrew $crew): string => $crew->slot_date->toDateString().'|'.$crew->facility_id.'|'.$crew->starts_at.'|'.$crew->ends_at)
            ->all();
    }
}
