<?php

namespace App\Actions\Transfers;

use App\Actions\Transportation\AddPickedNames;
use App\Data\Transfers\VanRunData;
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
        private SetTransportRunGuide $setGuide,
    ) {}

    /**
     * Put several transfers of the property on one van run: the same vehicle and driver (null for Not set) and, when
     * `pickupTime` (`H:i`) is given, the same pick-up time. Each transfer goes through `AssignTransfer`, so the same
     * checks and log apply; a new pick-up time keeps the charge and logs `reservation.transfer_time_changed`. A refusal
     * on any transfer rolls every change back. Ids of another property are refused as `transfer_not_found`. A van or
     * person typed by name is found or added first, in the same transaction, so a refusal adds nothing. The guide (null
     * for none) is set on each run the transfers end on through `SetTransportRunGuide`, so the run's crew is always
     * what the Dialog shows. See docs/24-transportation/09-transfers-page.md#put-on-a-van.
     *
     * @param  list<int>  $transferIds
     */
    public function __invoke(User $actor, Property $property, array $transferIds, VanRunData $picks): UnitTransferResult
    {
        try {
            return DB::transaction(function () use ($actor, $property, $transferIds, $picks): UnitTransferResult {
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

                if ($picks->hasNames()) {
                    $picks = $picks->withPickedIds(($this->addPickedNames)($actor, $property, TransportMode::Road, $picks->vehicleName, $picks->crewNames(), $picks->vehicleRegistration, $picks->crewPhones(), $picks->vehicleSeats));
                }

                $pickupTime = $picks->pickupTime;
                $guide = $picks->guideId === null ? null : TransportCrewMember::query()->withTrashed()->where('property_id', $property->id)->find($picks->guideId);

                if ($picks->guideId !== null && $guide === null) {
                    throw new TransferRunRefused(UnitTransferResult::REFUSAL_GUIDE_NOT_FOUND);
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

                    $result = ($this->assign)($actor, $transfer, $picks->vehicleId, $picks->driverId);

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
                    $refusal = ($this->setGuide)($actor, $run, $guide);

                    if ($refusal !== null) {
                        throw new TransferRunRefused($refusal);
                    }
                }

                return UnitTransferResult::done();
            });
        } catch (TransferRunRefused $refused) {
            return UnitTransferResult::refused($refused->getMessage());
        }
    }
}
