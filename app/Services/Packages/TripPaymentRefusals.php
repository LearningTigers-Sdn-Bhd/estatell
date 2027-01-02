<?php

namespace App\Services\Packages;

use App\Actions\Packages\PayTripResult;
use App\Actions\Packages\TripRefundResult;
use App\Services\Payments\PaymentRefusals;

/**
 * The message of a refused trip payment or refund, naming the lodge it is about. The Actions and their quotes share it.
 */
class TripPaymentRefusals
{
    public function __construct(private PaymentRefusals $paymentRefusals) {}

    /**
     * The errors to flash back to a form, keyed by field name.
     *
     * @return array<string, string>
     */
    public function errors(string $refusal, ?string $lodgeName): array
    {
        $isTripCode = in_array($refusal, [PayTripResult::REFUSAL_NOT_IN_TRIP, PayTripResult::REFUSAL_NOTHING_DUE, PayTripResult::REFUSAL_METHOD_MISSING, PayTripResult::REFUSAL_ACCESS_DENIED, TripRefundResult::REFUSAL_ACCESS_DENIED], true);

        return [$isTripCode ? PaymentRefusals::FORM : (string) array_key_first($this->paymentRefusals->errors($refusal)) => $this->message($refusal, $lodgeName)];
    }

    public function message(string $refusal, ?string $lodgeName): string
    {
        return match ($refusal) {
            PayTripResult::REFUSAL_NOT_IN_TRIP => __('This booking is not part of a trip.'),
            PayTripResult::REFUSAL_NOTHING_DUE => __('Nothing is owed on this trip, and none of its bookings is live.'),
            PayTripResult::REFUSAL_METHOD_MISSING => __(':lodge has no active payment method like this one. Add it there, or pick another method.', ['lodge' => $lodgeName]),
            PayTripResult::REFUSAL_ACCESS_DENIED => __('You cannot record payments at :lodge. Ask its owner for access with Record payment.', ['lodge' => $lodgeName]),
            TripRefundResult::REFUSAL_ACCESS_DENIED => __('You cannot make this refund at :lodge. Refund this stay only, or ask its owner for access with Refund payments.', ['lodge' => $lodgeName]),
            default => $lodgeName === null
                ? $this->paymentRefusals->message($refusal)
                : __(':lodge: :message', ['lodge' => $lodgeName, 'message' => $this->paymentRefusals->message($refusal)]),
        };
    }
}
