<?php

namespace App\Actions\Transfers;

use App\Actions\Transportation\AddPickedNames;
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
            return DB::transaction(function () use ($actor, $property, $facilityId, $date, $startsAt, $endsAt, $picks, $session): UnitTransferResult {
                $run = TransportRun::query()
                    ->ofMode(TransportMode::Road)
                    ->where('property_id', $property->id)
                    ->where('kind', RunKind::Activity->value)
                    ->where('facility_id', $facilityId)
                    ->whereDate('date', $date->toDateString())
                    ->where('slot_starts_at', $startsAt.':00')
                    ->where('slot_ends_at', $endsAt.':00')
                    ->with('crew')
                    ->lockForUpdate()
                    ->first();

                if ($picks->hasNames()) {
                    $picks = $picks->withPickedIds(($this->addPickedNames)($actor, $property, TransportMode::Road, $picks->vehicleName, $picks->crewNames(), $picks->vehicleRegistration, $picks->crewPhones(), $picks->vehicleSeats));
                }

                $log = fn (string $event, string $message, ?TransportRun $saved) => activity()
                    ->performedOn($property)
                    ->causedBy($actor)
                    ->event($event)
                    ->withProperties([
                        'property_id' => $property->id,
                        'transport_run_id' => $saved?->id,
                        'facility_id' => $facilityId,
                        'date' => $date->toDateString(),
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'vehicle_id' => $picks->vehicleId,
                        'driver_id' => $picks->driverId,
                        'leaves_at' => $saved === null ? null : substr((string) $saved->leaves_at, 0, 5),
                    ])
                    ->log($message);

                if ($picks->vehicleId === null && $picks->driverId === null) {
                    if ($run !== null) {
                        $run->crew()->detach();
                        $run->delete();
                        $log('activity_trip.removed', __(':activity :time removed from the van.', ['activity' => $session->activity, 'time' => $startsAt]), null);
                    }

                    return UnitTransferResult::done();
                }

                $currentDriverId = $run?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id;

                if ($picks->vehicleId !== null && $picks->vehicleId !== $run?->vehicle_id
                    && ! TransportVehicle::query()->ofMode(TransportMode::Road)->where('property_id', $property->id)->where('active', true)->whereKey($picks->vehicleId)->exists()) {
                    throw new TransferRunRefused(UnitTransferResult::REFUSAL_VEHICLE_NOT_FOUND);
                }

                if ($picks->driverId !== null && $picks->driverId !== $currentDriverId
                    && ! TransportCrewMember::query()->where('property_id', $property->id)->where('active', true)->whereKey($picks->driverId)->exists()) {
                    throw new TransferRunRefused(UnitTransferResult::REFUSAL_DRIVER_NOT_FOUND);
                }

                $guide = $picks->guideId === null ? null : TransportCrewMember::query()->withTrashed()->where('property_id', $property->id)->find($picks->guideId);

                if ($picks->guideId !== null && $guide === null) {
                    throw new TransferRunRefused(UnitTransferResult::REFUSAL_GUIDE_NOT_FOUND);
                }

                $run ??= new TransportRun([
                    'mode' => TransportMode::Road,
                    'property_id' => $property->id,
                    'date' => $date->toDateString(),
                    'kind' => RunKind::Activity,
                    'facility_id' => $facilityId,
                    'slot_starts_at' => $startsAt.':00',
                    'slot_ends_at' => $endsAt.':00',
                ]);
                $run->fill([
                    'vehicle_id' => $picks->vehicleId,
                    'leaves_at' => ($picks->pickupTime ?? ($run->exists ? substr((string) $run->leaves_at, 0, 5) : $startsAt)).':00',
                ])->save();

                // The driver alone first (clearing the old one, so the one-in-charge index never sees two rows), then the guide.
                $run->crew()->newPivotQuery()->where('in_charge', true)->update(['in_charge' => false]);
                $run->crew()->sync($picks->driverId === null ? [] : [$picks->driverId => ['in_charge' => true]]);
                $run->unsetRelation('crew');

                $refusal = ($this->setGuide)($actor, $run, $guide);

                if ($refusal !== null) {
                    throw new TransferRunRefused($refusal);
                }

                $log('activity_trip.assigned', __(':activity :time put on a van.', ['activity' => $session->activity, 'time' => $startsAt]), $run);

                return UnitTransferResult::done();
            });
        } catch (TransferRunRefused $refused) {
            return UnitTransferResult::refused($refused->getMessage());
        }
    }
}
