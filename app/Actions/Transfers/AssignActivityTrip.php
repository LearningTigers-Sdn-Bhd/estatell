<?php

namespace App\Actions\Transfers;

use App\Actions\Transportation\AddPickedNames;
use App\Data\Facilities\ActivityVanSessionData;
use App\Data\Transfers\VanRunData;
use App\Enums\RunKind;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Facilities\ActivityVanSessions;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use App\Services\Transfers\ActivityTrips;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AssignActivityTrip
{
    public const string REFUSAL_TRIP_NOT_FOUND = 'trip_not_found';

    public function __construct(
        private ActivityVanSessions $sessions,
        private AddPickedNames $addPickedNames,
        private SetTransportRunGuide $setGuide,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    /**
     * Put an activity trip (a booked session of an activity that needs a van, times `H:i`) on a van: its van run gets
     * the vehicle, the driver, the guide and the leave time (`pickupTime`; the session start, or the run's time, when
     * not given). With no vehicle and no driver the run is deleted, and the trip has no van yet. One run per session. A
     * van or person typed by name is found or added first, in the same transaction, so a refusal adds nothing. Refused
     * for a session with no live booking or an activity that does not need a van (`trip_not_found`), a date before the
     * business date (`date_closed`) and a van, driver or guide that cannot be picked. Logs `activity_trip.assigned` or
     * `activity_trip.removed`. See docs/24-transportation/12-activity-trips.md.
     */
    public function __invoke(User $actor, Property $property, int $facilityId, CarbonImmutable $date, string $startsAt, string $endsAt, VanRunData $picks): UnitTransferResult
    {
        if ($date->toDateString() < ($this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property))->toDateString()) {
            return UnitTransferResult::refused(VanJobResult::REFUSAL_DATE_CLOSED);
        }

        $session = $this->sessions->find($property, $facilityId, $date, $startsAt, $endsAt);

        if ($session === null) {
            return UnitTransferResult::refused(self::REFUSAL_TRIP_NOT_FOUND);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $session, $picks): UnitTransferResult {
                $run = $this->lockedRun($property, $session);

                if ($picks->hasNames()) {
                    $picks = $picks->withPickedIds(($this->addPickedNames)($actor, $property, TransportMode::Road, $picks->vehicleName, $picks->crewNames(), $picks->vehicleRegistration, $picks->crewPhones(), $picks->vehicleSeats));
                }

                if ($picks->vehicleId === null && $picks->driverId === null) {
                    $this->remove($actor, $property, $session, $run);

                    return UnitTransferResult::done();
                }

                $guide = $this->checkedGuide($property, $run, $picks);
                $run = $this->savedRun($property, $session, $run, $picks);
                $this->setDriver($run, $picks->driverId);
                $refusal = ($this->setGuide)($actor, $run, $guide);

                if ($refusal !== null) {
                    throw new TransferRunRefused($refusal);
                }

                $this->log($actor, $property, $session, 'activity_trip.assigned', __(':activity :time put on a van.', ['activity' => $session->activity, 'time' => $session->startsAt]), $run, $picks->driverId);

                return UnitTransferResult::done();
            });
        } catch (TransferRunRefused $refused) {
            return UnitTransferResult::refused($refused->getMessage());
        }
    }

    /** The session's van run, locked, with its crew, or null when it is on no van yet. */
    private function lockedRun(Property $property, ActivityVanSessionData $session): ?TransportRun
    {
        return TransportRun::query()
            ->ofMode(TransportMode::Road)
            ->where('property_id', $property->id)
            ->where('kind', RunKind::Activity->value)
            ->where('facility_id', $session->facilityId)
            ->whereDate('date', $session->date)
            ->where('slot_starts_at', $session->startsAt.':00')
            ->where('slot_ends_at', $session->endsAt.':00')
            ->with('crew')
            ->lockForUpdate()
            ->first();
    }

    private function remove(User $actor, Property $property, ActivityVanSessionData $session, ?TransportRun $run): void
    {
        if ($run === null) {
            return;
        }

        $run->crew()->detach();
        $run->delete();
        $this->log($actor, $property, $session, 'activity_trip.removed', __(':activity :time removed from the van.', ['activity' => $session->activity, 'time' => $session->startsAt]), null, null);
    }

    /**
     * Checks that a newly picked van and driver are active road picks of the property, and returns the picked guide.
     * The run's own van and driver stay pickable after they are turned off, as on a van run.
     *
     * @throws TransferRunRefused
     */
    private function checkedGuide(Property $property, ?TransportRun $run, VanRunData $picks): ?TransportCrewMember
    {
        if ($picks->vehicleId !== null && $picks->vehicleId !== $run?->vehicle_id
            && ! TransportVehicle::query()->ofMode(TransportMode::Road)->where('property_id', $property->id)->where('active', true)->whereKey($picks->vehicleId)->exists()) {
            throw new TransferRunRefused(UnitTransferResult::REFUSAL_VEHICLE_NOT_FOUND);
        }

        if ($picks->driverId !== null && $picks->driverId !== ActivityTrips::driverOf($run)?->id
            && ! TransportCrewMember::query()->where('property_id', $property->id)->where('active', true)->whereKey($picks->driverId)->exists()) {
            throw new TransferRunRefused(UnitTransferResult::REFUSAL_DRIVER_NOT_FOUND);
        }

        if ($picks->guideId === null) {
            return null;
        }

        return TransportCrewMember::query()->withTrashed()->where('property_id', $property->id)->find($picks->guideId)
            ?? throw new TransferRunRefused(UnitTransferResult::REFUSAL_GUIDE_NOT_FOUND);
    }

    /** The session's run with the van and leave time: the picked time, else the run's own, else the session start. */
    private function savedRun(Property $property, ActivityVanSessionData $session, ?TransportRun $run, VanRunData $picks): TransportRun
    {
        $run ??= new TransportRun([
            'mode' => TransportMode::Road,
            'property_id' => $property->id,
            'date' => $session->date,
            'kind' => RunKind::Activity,
            'facility_id' => $session->facilityId,
            'slot_starts_at' => $session->startsAt.':00',
            'slot_ends_at' => $session->endsAt.':00',
        ]);
        $run->fill([
            'vehicle_id' => $picks->vehicleId,
            'leaves_at' => ($picks->pickupTime ?? ($run->exists ? substr((string) $run->leaves_at, 0, 5) : $session->startsAt)).':00',
        ])->save();

        return $run;
    }

    /**
     * Makes the driver the run's only crew row in charge. The old row is cleared first, so the one-in-charge index never
     * sees two; the guide is set after.
     */
    private function setDriver(TransportRun $run, ?int $driverId): void
    {
        $run->crew()->newPivotQuery()->where('in_charge', true)->update(['in_charge' => false]);
        $run->crew()->sync($driverId === null ? [] : [$driverId => ['in_charge' => true]]);
        $run->unsetRelation('crew');
    }

    private function log(User $actor, Property $property, ActivityVanSessionData $session, string $event, string $message, ?TransportRun $run, ?int $driverId): void
    {
        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event($event)
            ->withProperties([
                'property_id' => $property->id,
                'transport_run_id' => $run?->id,
                'facility_id' => $session->facilityId,
                'date' => $session->date,
                'starts_at' => $session->startsAt,
                'ends_at' => $session->endsAt,
                'vehicle_id' => $run?->vehicle_id,
                'driver_id' => $driverId,
                'leaves_at' => $run === null ? null : substr((string) $run->leaves_at, 0, 5),
            ])
            ->log($message);
    }
}
