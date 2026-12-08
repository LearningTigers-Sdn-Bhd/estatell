<?php

namespace App\Actions\Transfers;

use App\Actions\Transportation\AddPickedNames;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignTransferRun
{
    public function __construct(
        private AssignTransfer $assign,
        private AddPickedNames $addPickedNames,
    ) {}

    /**
     * Put several transfers of the property on one van run: the same vehicle and driver (null for Not set) and, when
     * `$pickupTime` (`H:i`) is given, the same pick-up time. Each transfer goes through `AssignTransfer`, so the same
     * checks and log apply; a new pick-up time keeps the charge and logs `reservation.transfer_time_changed`. A refusal
     * on any transfer rolls every change back. Ids of another property are refused as `transfer_not_found`. A van or
     * driver typed by name (`$vehicleName`, `$driverName`) is found or added first, in the same transaction, so a
     * refusal adds nothing. A new van gets `$vehicleRegistration` and `$vehicleSeats`, and a new driver `$driverPhone`, when given.
     * The guide (`$guideId`, or `$guideName` with `$guidePhone` for a new one; null for none) becomes the only crew
     * member not in charge on each run the transfers end on, so the run's crew is always what the Dialog shows. A guide
     * who is also the run's driver is not added twice. See docs/24-transportation/09-transfers-page.md#put-on-a-van.
     *
     * @param  list<int>  $transferIds
     */
    public function __invoke(User $actor, Property $property, array $transferIds, ?int $vehicleId, ?int $driverId, ?string $pickupTime, ?string $vehicleName = null, ?string $driverName = null, ?string $vehicleRegistration = null, ?string $driverPhone = null, ?int $vehicleSeats = null, ?int $guideId = null, ?string $guideName = null, ?string $guidePhone = null): UnitTransferResult
    {
        try {
            return DB::transaction(function () use ($actor, $property, $transferIds, $vehicleId, $driverId, $pickupTime, $vehicleName, $driverName, $vehicleRegistration, $driverPhone, $vehicleSeats, $guideId, $guideName, $guidePhone): UnitTransferResult {
                $transfers = UnitTransportLeg::query()->ofMode(TransportMode::Road)
                    ->where('property_id', $property->id)
                    ->whereKey($transferIds)
                    ->with('reservationUnit.reservation')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($transfers->count() !== count(array_unique($transferIds))) {
                    throw new TransferRunRefused('transfer_not_found');
                }

                if ($vehicleName !== null || $driverName !== null || $guideName !== null) {
                    $phones = array_filter([
                        AddPickedNames::key($guideName) => $guideName === null ? null : $guidePhone,
                        AddPickedNames::key($driverName) => $driverName === null ? null : $driverPhone,
                    ]);
                    $picked = ($this->addPickedNames)($actor, $property, TransportMode::Road, $vehicleName, array_values(array_filter([$driverName, $guideName])), $vehicleRegistration, $phones, $vehicleSeats);
                    $vehicleId = $vehicleName === null ? $vehicleId : $picked['vehicleId'];
                    $driverId = $driverName === null ? $driverId : $picked['crewIds'][AddPickedNames::key($driverName)];
                    $guideId = $guideName === null ? $guideId : $picked['crewIds'][AddPickedNames::key($guideName)];
                }

                foreach ($transfers as $transfer) {
                    // The time first, so the transfer lands on the run of its new time.
                    if ($pickupTime !== null && substr($transfer->pickup_time, 0, 5) !== $pickupTime) {
                        $from = substr($transfer->pickup_time, 0, 5);
                        $transfer->update(['pickup_time' => $pickupTime.':00']);

                        activity()
                            ->performedOn($transfer->reservationUnit->reservation)
                            ->causedBy($actor)
                            ->event('reservation.transfer_time_changed')
                            ->withProperties([
                                'property_id' => $property->id,
                                'reservation_unit_id' => $transfer->reservation_unit_id,
                                'direction' => $transfer->direction->value,
                                'from' => $from,
                                'to' => $pickupTime,
                            ])
                            ->log(__(':direction pick-up time :from → :to.', ['direction' => $transfer->direction->label(TransportMode::Road), 'from' => $from, 'to' => $pickupTime]));
                    }

                    $result = ($this->assign)($actor, $transfer, $vehicleId, $driverId);

                    if ($result->isRefused()) {
                        throw new TransferRunRefused((string) $result->refusal);
                    }
                }

                $runs = TransportRun::query()
                    ->whereKey(UnitTransportLeg::query()->whereKey($transfers->modelKeys())->whereNotNull('transport_run_id')->pluck('transport_run_id'))
                    ->with('crew')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($runs as $run) {
                    $this->setGuide($actor, $run, $guideId);
                }

                return UnitTransferResult::done();
            });
        } catch (TransferRunRefused $refused) {
            return UnitTransferResult::refused($refused->getMessage());
        }
    }

    /**
     * Make `$guideId` the run's only crew member not in charge, or remove the guide with null. A guide who is not already
     * on the run must be an available crew member of the run's property. Logs `van_run.guide_set` when it changes.
     */
    private function setGuide(User $actor, TransportRun $run, ?int $guideId): void
    {
        $driverId = $run->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id;
        $wanted = $guideId === null || $guideId === $driverId ? [] : [$guideId];
        $current = $run->crew->reject(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)->modelKeys();

        if ($current === $wanted) {
            return;
        }

        if ($wanted !== [] && ! in_array($guideId, $current, true)
            && ! TransportCrewMember::query()->where('property_id', $run->property_id)->where('active', true)->whereKey($guideId)->exists()) {
            throw new TransferRunRefused(UnitTransferResult::REFUSAL_GUIDE_NOT_FOUND);
        }

        $run->crew()->detach($current);

        if ($wanted !== []) {
            $run->crew()->attach($guideId, ['in_charge' => false]);
        }

        $guide = $wanted === [] ? null : TransportCrewMember::query()->find($guideId);

        activity()
            ->performedOn($run)
            ->causedBy($actor)
            ->event('van_run.guide_set')
            ->withProperties(['property_id' => $run->property_id, 'transport_crew_id' => $guide?->id])
            ->log($guide === null ? __('Guide removed from the van run.') : __('Guide set: :name.', ['name' => $guide->name]));
    }
}
