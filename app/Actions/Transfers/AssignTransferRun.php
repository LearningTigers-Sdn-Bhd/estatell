<?php

namespace App\Actions\Transfers;

use App\Actions\Transportation\AddPickedNames;
use App\Enums\TransportMode;
use App\Models\Property;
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
     * refusal adds nothing. A new van gets `$vehicleRegistration` and `$vehicleSeats`, and a new driver `$driverPhone`, when given. See docs/24-transportation/09-transfers-page.md#put-on-a-van.
     *
     * @param  list<int>  $transferIds
     */
    public function __invoke(User $actor, Property $property, array $transferIds, ?int $vehicleId, ?int $driverId, ?string $pickupTime, ?string $vehicleName = null, ?string $driverName = null, ?string $vehicleRegistration = null, ?string $driverPhone = null, ?int $vehicleSeats = null): UnitTransferResult
    {
        try {
            return DB::transaction(function () use ($actor, $property, $transferIds, $vehicleId, $driverId, $pickupTime, $vehicleName, $driverName, $vehicleRegistration, $driverPhone, $vehicleSeats): UnitTransferResult {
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

                if ($vehicleName !== null || $driverName !== null) {
                    $picked = ($this->addPickedNames)($actor, $property, TransportMode::Road, $vehicleName, $driverName === null ? [] : [$driverName], $vehicleRegistration, $driverName === null || $driverPhone === null ? [] : [AddPickedNames::key($driverName) => $driverPhone], $vehicleSeats);
                    $vehicleId = $vehicleName === null ? $vehicleId : $picked['vehicleId'];
                    $driverId = $driverName === null ? $driverId : $picked['crewIds'][AddPickedNames::key($driverName)];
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

                return UnitTransferResult::done();
            });
        } catch (TransferRunRefused $refused) {
            return UnitTransferResult::refused($refused->getMessage());
        }
    }
}
