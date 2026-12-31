<?php

namespace App\Services\Packages;

use App\Actions\Packages\PayTripResult;
use App\Services\Payments\PaymentRefusals;

/**
 * The message of a refused trip payment, naming the lodge it is about. `PayTrip` and its quote share it.
 */
class TripPaymentRefusals
{
    public function __construct(private PaymentRefusals $paymentRefusals) {}

    public function message(string $refusal, ?string $lodgeName): string
    {
        return match ($refusal) {
            PayTripResult::REFUSAL_NOT_IN_TRIP => __('This booking is not part of a trip.'),
            PayTripResult::REFUSAL_METHOD_MISSING => __(':lodge has no active payment method like this one. Add it there, or pick another method.', ['lodge' => $lodgeName]),
            PayTripResult::REFUSAL_ACCESS_DENIED => __('You cannot record payments at :lodge. Ask its owner for access with Record payment.', ['lodge' => $lodgeName]),
            default => $lodgeName === null
                ? $this->paymentRefusals->message($refusal)
                : __(':lodge: :message', ['lodge' => $lodgeName, 'message' => $this->paymentRefusals->message($refusal)]),
        };
    }
}
