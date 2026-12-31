<?php

namespace App\Services\Portal;

use App\Actions\Portal\PortalBookingResult;
use App\Actions\Reservations\AttachGuestResult;
use App\Actions\Reservations\BookingResult;
use App\Actions\Reservations\ReservationResult;
use App\Actions\Transportation\TransportLegResult;
use App\Enums\TransportMode;
use App\Services\Rates\RateQuote;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * The words the company portal shows for a refusal, and the form field each one belongs to. A code that is not listed
 * gets the generic message and is logged, never shown. See docs/23-company-portal/01-company-portal.md#booking.
 */
class PortalBookingMessages
{
    public const string FORM = 'form';

    /**
     * Form errors keyed by field: `form`, `guests.{index}.full_name` for a guest, `legs.{mode}.{direction}` for a leg,
     * or `lines.{index}.{field}` for a refusal that belongs to a line.
     *
     * @return array<string, string>
     */
    public function errors(PortalBookingResult $result): array
    {
        if ($result->leg !== null) {
            return ['legs.'.$result->leg => $this->legMessage((string) $result->refusal, TransportMode::from((string) strtok($result->leg, '.')))];
        }

        [$field, $message] = $this->entry((string) $result->refusal, $result->date, $result->violations, $result->left);

        if ($field === 'guest_name') {
            return $result->guestIndex === null ? [self::FORM => $message] : ["guests.{$result->guestIndex}.full_name" => $message];
        }

        if ($result->lineIndex !== null && $field !== self::FORM) {
            return ["lines.{$result->lineIndex}.{$field}" => $message];
        }

        return [self::FORM => $message];
    }

    /**
     * The message alone, for a toast or a line error.
     *
     * @param  list<string>  $violations
     */
    public function message(string $code, ?CarbonInterface $date = null, array $violations = []): string
    {
        return $this->entry($code, $date, $violations)[1];
    }

    /**
     * The message for a line that asks for more rooms or beds than are left.
     */
    public function onlyLeft(int $left): string
    {
        return $this->entry(PortalBookingResult::REFUSAL_NOT_ENOUGH_LEFT, null, [], $left)[1];
    }

    /**
     * @param  list<string>  $violations
     * @return array{0: string, 1: string}
     */
    private function entry(string $code, ?CarbonInterface $date, array $violations, ?int $left = null): array
    {
        $day = $date?->format('d M Y');

        return match ($code) {
            PortalBookingResult::REFUSAL_COMPANY_SUSPENDED => [self::FORM, __('Your company can\'t book at this property right now. Contact the property.')],
            ReservationResult::REFUSAL_NOT_AVAILABLE => ['room_type_id', $day === null ? __('Not available for these dates.') : __('Not available on :date.', ['date' => $day])],
            PortalBookingResult::REFUSAL_TOO_MANY_UNITS => [self::FORM, __('A booking can have up to 99 rooms and beds.')],
            PortalBookingResult::REFUSAL_NOT_ENOUGH_LEFT => ['rooms', __('Only :count left for these dates.', ['count' => (int) $left])],
            ReservationResult::REFUSAL_RESTRICTED => ['room_type_id', $violations === [] ? __('This stay breaks a rate restriction.') : implode(' ', $violations)],
            RateQuote::REFUSAL_STAY_LENGTH_MISMATCH => ['room_type_id', __('This package sells a fixed number of nights.')],
            ReservationResult::REFUSAL_RATE_PLAN_CHANGED => ['room_type_id', __('The rate plan changed while you were booking. Check the price and try again.')],
            ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED => ['room_type_id', __('This room type is not sold on this rate. Pick another room type.')],
            ReservationResult::REFUSAL_CHILD_AGE_INVALID => ['child_ages', __('A child age must be from 0 to 17.')],
            PortalBookingResult::REFUSAL_TOO_MANY_CHILDREN => ['child_ages', __('Too many children for this room type.')],
            PortalBookingResult::REFUSAL_TOO_MANY_ADULTS => ['adults', __('Too many adults for this room type.')],
            BookingResult::REFUSAL_GUEST_NAME_REQUIRED => ['guest_name', __('Enter a guest name for each room.')],
            ReservationResult::REFUSAL_CREDIT_LIMIT_EXCEEDED => [self::FORM, __('This booking would take the company over its credit limit. Contact the property.')],
            PortalBookingResult::REFUSAL_PLAN_NOT_VISIBLE => ['rate_plan_id', __('This rate is not available. Pick another rate.')],
            PortalBookingResult::REFUSAL_PRICE_CHANGED => [self::FORM, __('The price changed. Check the new total and confirm again.')],
            PortalBookingResult::REFUSAL_NOT_EDITABLE => [self::FORM, __('The guests can no longer change. Contact the property.')],
            PortalBookingResult::REFUSAL_GUEST_NOT_FOUND => [self::FORM, __('The guests of this booking changed. Reload the page and try again.')],
            AttachGuestResult::REFUSAL_UNIT_FULL => [self::FORM, __('This room has no space for another guest. Ask the property to add a guest.')],
            AttachGuestResult::REFUSAL_BED_UNIT_FULL => [self::FORM, __('A bed holds one guest.')],
            AttachGuestResult::REFUSAL_UNIT_NOT_OPEN => [self::FORM, __('The guests can no longer change. Contact the property.')],
            PortalBookingResult::REFUSAL_PAST_CUT_OFF => [self::FORM, __('The free cancellation period has ended. Ask the property to cancel.')],
            PortalBookingResult::REFUSAL_NOT_CANCELLABLE => [self::FORM, __('This booking cannot be cancelled or have a cancellation requested now.')],
            PortalBookingResult::REFUSAL_ALREADY_REQUESTED => [self::FORM, __('You already asked the property to cancel this booking.')],
            default => $this->generic($code),
        };
    }

    /**
     * The words for a refused leg, by mode. A code that is not listed gets the generic message and is logged.
     */
    private function legMessage(string $code, TransportMode $mode): string
    {
        $boat = $mode === TransportMode::Boat;

        return match ($code) {
            TransportLegResult::REFUSAL_DEPARTURE_NOT_FOUND, TransportLegResult::REFUSAL_DEPARTURE_CANCELLED => __('This boat is not available. Pick another.'),
            TransportLegResult::REFUSAL_TIME_REQUIRED => $boat ? __('Enter the boat time for a charter or own boat.') : __('Enter the pick-up time.'),
            TransportLegResult::REFUSAL_ROUTE_NOT_FOUND => $boat ? __('This boat route is not available. Pick another.') : __('This transfer route is no longer offered. Pick another or leave it out.'),
            TransportLegResult::REFUSAL_CHARGE_NOT_FOUND => $boat ? __('This boat can\'t be priced right now. Leave it out and ask the property.') : __('This transfer can\'t be priced right now. Leave it out and ask the property.'),
            default => $this->generic($code)[1],
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function generic(string $code): array
    {
        Log::warning('Company portal booking refused.', ['code' => $code]);

        return [self::FORM, __('This booking cannot be made. Contact the property.')];
    }
}
