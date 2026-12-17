<?php

namespace App\Services\Transfers;

use App\Data\Facilities\ActivityVanBookingData;
use App\Data\Facilities\ActivityVanSessionData;
use App\Data\Transfers\ActivityTripData;
use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Services\Facilities\ActivityVanSessions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The activity trips of a date range for the Transfers page: every booked session of an activity that needs a van
 * (`ActivityVanSessions`), with its van run when staff put it on one. A run whose session has no live booking left is
 * not shown. See docs/24-transportation/12-activity-trips.md.
 */
class ActivityTrips
{
    public function __construct(private ActivityVanSessions $sessions) {}

    /**
     * @return list<ActivityTripData>
     */
    public function trips(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $canViewGuest): array
    {
        return array_map(fn (array $pair): ActivityTripData => $pair['trip'], $this->withRuns($property, $from, $to, $canViewGuest));
    }

    /**
     * Each trip with its van run (loaded with `vehicle` and `crew`), or null with no van yet, for a reader that prints the
     * van, such as the Transfer Manifest.
     *
     * @return list<array{trip: ActivityTripData, run: TransportRun|null}>
     */
    public function withRuns(Property $property, CarbonImmutable $from, CarbonImmutable $to, bool $canViewGuest): array
    {
        $sessions = $this->sessions->sessions($property, $from, $to, $canViewGuest);

        if ($sessions === []) {
            return [];
        }

        $runs = $this->runsQuery($property)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->keyBy(fn (TransportRun $run): string => ActivityVanSessionData::keyOf((int) $run->facility_id, $run->date->toDateString(), self::hourMinute($run->slot_starts_at), self::hourMinute($run->slot_ends_at)));

        return array_map(function (ActivityVanSessionData $session) use ($runs): array {
            $run = $runs->get($session->key);

            return ['trip' => $this->trip($session, $run), 'run' => $run];
        }, $sessions);
    }

    /**
     * "Lodge van · Ali" for the Session Sheet: the van and driver of the session's trip, or null when it is on no van.
     */
    public function vanLabel(Property $property, int $facilityId, CarbonImmutable $date, string $startsAt, string $endsAt): ?string
    {
        $run = $this->runsQuery($property)
            ->where('facility_id', $facilityId)
            ->whereDate('date', $date->toDateString())
            ->where('slot_starts_at', $startsAt.':00')
            ->where('slot_ends_at', $endsAt.':00')
            ->first();
        $label = implode(' · ', array_filter([$run?->vehicle?->name, self::driverOf($run)?->name]));

        return $label === '' ? null : $label;
    }

    /**
     * The driver of a van run: the crew member in charge.
     */
    public static function driverOf(?TransportRun $run): ?TransportCrewMember
    {
        return $run?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);
    }

    private function trip(ActivityVanSessionData $session, ?TransportRun $run): ActivityTripData
    {
        $leavesAt = $run === null ? $session->startsAt : self::hourMinute($run->leaves_at);
        $minutes = self::minutes($session->endsAt) - self::minutes($leavesAt);

        return new ActivityTripData(
            key: $session->key,
            facilityId: $session->facilityId,
            activity: $session->activity,
            date: $session->date,
            startsAt: $session->startsAt,
            endsAt: $session->endsAt,
            leavesAt: $leavesAt,
            minutes: $minutes > 0 ? $minutes : null,
            runId: $run?->id,
            vehicleId: $run?->vehicle_id,
            driverId: self::driverOf($run)?->id,
            guideId: $run?->crew->first(fn (TransportCrewMember $member): bool => ! $member->pivot->in_charge)?->id,
            activityGuide: $session->activityGuide,
            pax: array_sum(array_map(fn (ActivityVanBookingData $booking): int => $booking->pax, $session->bookings)),
            bookings: $session->bookings,
        );
    }

    /**
     * The property's activity runs, with their van and crew.
     *
     * @return Builder<TransportRun>
     */
    private function runsQuery(Property $property): Builder
    {
        return TransportRun::query()
            ->ofMode(TransportMode::Road)
            ->where('property_id', $property->id)
            ->where('kind', RunKind::Activity->value)
            ->with(['crew', 'vehicle']);
    }

    /** "08:30" of a time column ("08:30:00"). */
    private static function hourMinute(?string $time): string
    {
        return substr((string) $time, 0, 5);
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
