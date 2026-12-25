<?php

namespace App\Http\Requests\Reservations;

/**
 * The Cancel unit form: the policy fee choices, and the tick that an OTA booking is already cancelled on the OTA.
 */
class CancelUnitRequest extends UnitPolicyFeeRequest
{
    use ConfirmsCancelledOnOta;

    public function rules(): array
    {
        return [...parent::rules(), ...$this->cancelledOnOtaRules()];
    }
}
