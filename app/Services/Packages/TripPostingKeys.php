<?php

namespace App\Services\Packages;

use App\Models\Event;
use App\Models\PackageStay;
use App\Models\Payment;
use App\Models\Reservation;
use Ramsey\Uuid\Uuid;

/**
 * The posting keys of one payment or refund form that can cover the whole trip or one stay. The parts of a whole trip
 * posting derive their keys from the form's key, so each scope looks for the keys of both: a form sent again with the
 * other choice posts nothing twice. It writes nothing. See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripPostingKeys
{
    /**
     * The form key of the share of one stay or day trip in a whole trip payment.
     */
    public function share(string $formKey, Reservation|Event $booking): string
    {
        return $this->shareKey($formKey, $booking->id, $booking instanceof Event);
    }

    private function shareKey(string $formKey, int $id, bool $isDayTrip): string
    {
        return Uuid::uuid5($formKey, ($isDayTrip ? 'trip-event:' : 'trip-stay:').$id)->toString();
    }

    /**
     * The form key of one share's part of a whole trip refund.
     */
    public function refundPart(string $formKey, Payment $share): string
    {
        return Uuid::uuid5($formKey, 'trip-refund:'.$share->id)->toString();
    }

    /**
     * Every line key a payment form may have posted: for one stay, and for each stay and day trip of the reservation's trip.
     *
     * @return non-empty-list<string>
     */
    public function payments(string $formKey, Reservation $reservation): array
    {
        $tripId = PackageStay::query()->where('reservation_id', $reservation->id)->value('package_group_id');
        $stays = $tripId === null ? [] : PackageStay::query()->where('package_group_id', $tripId)->pluck('reservation_id')->all();

        $dayTrips = $tripId === null ? [] : Event::query()->where('trip_id', $tripId)->pluck('id')->all();

        return [
            'payment:'.$formKey,
            ...array_values(array_map(fn (int $id): string => 'payment:'.$this->shareKey($formKey, $id, false), $stays)),
            ...array_values(array_map(fn (int $id): string => 'payment:'.$this->shareKey($formKey, $id, true), $dayTrips)),
        ];
    }

    /**
     * Every line key a refund form may have posted on one payment: for that payment alone, and as its part of a whole trip
     * refund.
     *
     * @return non-empty-list<string>
     */
    public function refunds(string $formKey, Payment $payment): array
    {
        return ['refund:'.$formKey, ...($payment->trip_id === null ? [] : ['refund:'.$this->refundPart($formKey, $payment)])];
    }

    /**
     * Whether a posting of this form covers one stay only, not the whole trip.
     */
    public function isForOneStay(Payment $posted, string $formKey): bool
    {
        return str_ends_with((string) $posted->folioLine->idempotency_key, ':'.$formKey);
    }
}
