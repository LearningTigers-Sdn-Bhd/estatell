<?php

namespace App\Http\Requests\Reservations;

use App\Models\Reservation;
use App\Services\Reservations\OtaCancelNotice;

/**
 * Cancelling here does not cancel the booking on the OTA, so a booking made on an OTA needs staff to say
 * it is already cancelled there. The form says it when it is opened through its "still here" link. Any other booking ignores the field. See docs/18-front-desk/01-check-in-and-check-out.md#ota-bookings.
 */
trait ConfirmsCancelledOnOta
{
    /**
     * @return array<string, list<string>>
     */
    protected function cancelledOnOtaRules(): array
    {
        return $this->otaName() === null
            ? ['cancelled_on_ota' => ['exclude']]
            : ['cancelled_on_ota' => ['accepted']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cancelled_on_ota.accepted' => __('Cancel it on :ota first.', ['ota' => (string) $this->otaName()]),
        ];
    }

    /** Staff confirmed it. Always false for a booking that was not made on an OTA. */
    public function cancelledOnOta(): bool
    {
        return $this->otaName() !== null && $this->boolean('cancelled_on_ota');
    }

    private function otaName(): ?string
    {
        /** @var Reservation $reservation */
        $reservation = $this->route('reservation');

        return app(OtaCancelNotice::class)->otaName($reservation);
    }
}
