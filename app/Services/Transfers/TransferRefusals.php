<?php

namespace App\Services\Transfers;

use App\Actions\Transfers\AssignActivityTrip;
use App\Actions\Transfers\UnitTransferResult;
use App\Actions\Transfers\VanJobResult;

/**
 * The words and the form field of each land transfer and van job refusal.
 */
class TransferRefusals
{
    /**
     * @return array<string, string> One field and its message.
     */
    public function errors(string $refusal): array
    {
        return match ($refusal) {
            UnitTransferResult::REFUSAL_UNIT_NOT_OPEN => ['form' => __('This room can no longer change this transfer.')],
            UnitTransferResult::REFUSAL_ROUTE_NOT_FOUND => ['transfer_route_id' => __('Pick an available route of this direction.')],
            UnitTransferResult::REFUSAL_CHARGE_NOT_FOUND => ['mode' => __('This route\'s price is not available. Turn its charge item on or change the route\'s price.')],
            UnitTransferResult::REFUSAL_VEHICLE_NOT_FOUND => ['transfer_vehicle_id' => __('Pick an available vehicle.')],
            UnitTransferResult::REFUSAL_DRIVER_NOT_FOUND => ['transfer_driver_id' => __('Pick an available driver.')],
            UnitTransferResult::REFUSAL_GUIDE_NOT_FOUND => ['transfer_guide_id' => __('Pick an available guide.')],
            'transfer_not_found' => ['form' => __('A transfer is no longer on the run sheet. Reload the page.')],
            AssignActivityTrip::REFUSAL_TRIP_NOT_FOUND => ['form' => __('This activity has no booking at that time any more. Reload the page.')],
            VanJobResult::REFUSAL_DATE_CLOSED => ['form' => __('This date is closed. Past dates are read only.')],
            VanJobResult::REFUSAL_JOB_NOT_FOUND => ['form' => __('That job is no longer there. Reload the page.')],
            VanJobResult::REFUSAL_JOB_DONE => ['form' => __('This job is done. Untick Done first.')],
            default => ['form' => __('The transfer could not be saved.')],
        };
    }
}
