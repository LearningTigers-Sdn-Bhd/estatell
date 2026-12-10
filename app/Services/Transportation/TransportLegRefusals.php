<?php

namespace App\Services\Transportation;

use App\Actions\Transportation\TransportLegResult;
use App\Enums\TransportMode;

/**
 * The words and the form field of each leg refusal (`TransportLegResult`). The fields are those of the leg Dialog; the
 * booking form and Set transport put the message on their own field. Replaced the boat trip words of
 * `ReservationRefusals` and the leg words of `TransferRefusals` in step 11.
 */
class TransportLegRefusals
{
    public const FORM = 'form';

    /**
     * @return array<string, string> One field and its message.
     */
    public function errors(string $code, TransportMode $mode, ?string $detail = null): array
    {
        [$field, $message] = match ($code) {
            TransportLegResult::REFUSAL_MODE_OFF => [self::FORM, __(':mode is not on for this property.', ['mode' => $mode->featureLabel()])],
            TransportLegResult::REFUSAL_UNIT_NOT_OPEN => [self::FORM, $mode === TransportMode::Boat
                ? __('This unit cannot take a boat trip in its current status.')
                : __('This room can no longer change this transfer.')],
            TransportLegResult::REFUSAL_DAY_USE => [self::FORM, __('Day use bookings have no boat trips.')],
            TransportLegResult::REFUSAL_CHARGE_TYPE => ['charge_type', __('Pick how this leg is charged.')],
            TransportLegResult::REFUSAL_DEPARTURE_NOT_FOUND => ['transport_departure_id', __('This boat is not available for this direction. Choose another.')],
            TransportLegResult::REFUSAL_DEPARTURE_CANCELLED => ['transport_departure_id', $detail ?? __('This boat does not run on that date. Choose another.')],
            TransportLegResult::REFUSAL_ROUTE_NOT_FOUND => ['transport_route_id', __('Pick an available route.')],
            TransportLegResult::REFUSAL_TIME_REQUIRED => ['time', __('Enter the time.')],
            TransportLegResult::REFUSAL_CHARGE_NOT_FOUND => $mode === TransportMode::Boat
                ? ['transport_departure_id', __("This boat's fare is not available. Turn it on or change the departure's fare.")]
                : ['charge_type', __("This route's price is not available. Turn its charge item on or change the route's price.")],
            TransportLegResult::REFUSAL_PART_NOT_ALLOWED => [self::FORM, __('Only a transfer can have parts, up to 5.')],
            TransportLegResult::REFUSAL_PREVIOUS_PART_MISSING => [self::FORM, __('Add the part before this one first.')],
            default => [self::FORM, __('This change was refused.')],
        };

        return [$field => $message];
    }

    /** The message alone, for a toast or another form's field. */
    public function message(string $code, TransportMode $mode, ?string $detail = null): string
    {
        return (string) current($this->errors($code, $mode, $detail));
    }

    /**
     * The error of a refused batch, on the form, naming the unit: "Double · 104: Enter the time."
     *
     * @return array<string, string>
     */
    public function batchErrors(string $code, string $unitLabel, ?string $detail = null): array
    {
        return [self::FORM => $unitLabel.': '.$this->message($code, TransportMode::Boat, $detail)];
    }
}
