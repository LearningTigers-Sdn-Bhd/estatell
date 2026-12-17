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
        $runs = $this->runs($property, $from, $to);

        return array_map(function (ActivityVanSessionData $session) use ($runs): ActivityTripData {
            $run = $runs[self::slotKey($session->facilityId, $session->date, $session->startsAt, $session->endsAt)] ?? null;
            $leavesAt = $run === null ? $session->startsAt : substr((string) $run->leaves_at, 0, 5);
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
                driverId: $run?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id,
                guideId: $run?->crew->first(fn (TransportCrewMember $member): bool => ! $member->pivot->in_charge)?->id,
                activityGuide: $session->activityGuide,
                pax: array_sum(array_map(fn (ActivityVanBookingData $booking): int => $booking->pax, $session->bookings)),
                bookings: $session->bookings,
            );
        }, $this->sessions->sessions($property, $from, $to, $canViewGuest));
    }

    /**
     * "Lodge van · Ali" for the Session Sheet: the van and driver of the session's trip, or null when it is on no van.
     */
    public function vanLabel(Property $property, int $facilityId, CarbonImmutable $date, string $startsAt, string $endsAt): ?string
    {
        $run = $this->runs($property, $date, $date)[self::slotKey($facilityId, $date->toDateString(), $startsAt, $endsAt)] ?? null;

        if ($run === null) {
            return null;
        }

        $driver = $run->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);
        $label = implode(' · ', array_filter([$run->vehicle?->name, $driver?->name]));

        return $label === '' ? null : $label;
    }

    /**
     * The activity runs of the dates, keyed by `slotKey()`.
     *
     * @return array<string, TransportRun>
     */
    public function runs(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return TransportRun::query()
            ->ofMode(TransportMode::Road)
            ->where('property_id', $property->id)
            ->where('kind', RunKind::Activity->value)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->with(['crew', 'vehicle'])
            ->get()
            ->keyBy(fn (TransportRun $run): string => self::slotKey((int) $run->facility_id, $run->date->toDateString(), substr((string) $run->slot_starts_at, 0, 5), substr((string) $run->slot_ends_at, 0, 5)))
            ->all();
    }

    public static function slotKey(int $facilityId, string $date, string $startsAt, string $endsAt): string
    {
        return "{$facilityId}.{$date}.{$startsAt}-{$endsAt}";
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
