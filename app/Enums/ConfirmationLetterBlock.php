<?php

namespace App\Enums;

/**
 * A block the confirmation letter can print. A block with a parent adds to its parent's line ("from 15:00" after the
 * dates, the main guest on each room line, the rate plan after the rooms), so it follows its parent and has no order of its own.
 * See docs/12-reservations/17-confirmation-letter.md#blocks.
 */
enum ConfirmationLetterBlock: string
{
    case Recipient = 'recipient';
    case StayDates = 'stay_dates';
    case CheckInOutTimes = 'check_in_out_times';
    case Rooms = 'rooms';
    case MainGuest = 'main_guest';
    case RatePlan = 'rate_plan';
    case Inclusions = 'inclusions';
    case ExternalReference = 'external_reference';
    case Itinerary = 'itinerary';
    case TotalPrice = 'total_price';
    case DepositPaid = 'deposit_paid';
    case BalanceDue = 'balance_due';
    case CancellationPolicy = 'cancellation_policy';
    case PaymentDetails = 'payment_details';

    public function label(): string
    {
        return match ($this) {
            self::Recipient => __('Recipient'),
            self::StayDates => __('Stay dates'),
            self::CheckInOutTimes => __('Check-in and check-out times'),
            self::Rooms => __('Rooms'),
            self::MainGuest => __('Main guest'),
            self::RatePlan => __('Rate plan'),
            self::Inclusions => __('Inclusions'),
            self::ExternalReference => __('Your reference'),
            self::Itinerary => __('Your trip'),
            self::TotalPrice => __('Total price'),
            self::DepositPaid => __('Deposit paid'),
            self::BalanceDue => __('Balance due'),
            self::CancellationPolicy => __('Cancellation policy'),
            self::PaymentDetails => __('Payment details'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Recipient => __("The booker's name and address."),
            self::StayDates => __('Arrival and departure with the weekday, and the length of stay.'),
            self::CheckInOutTimes => __('"from 15:00" and "by 12:00" after the dates.'),
            self::Rooms => __('One line per room: room type and number of guests.'),
            self::MainGuest => __('The main guest of each room, in brackets after the guests.'),
            self::RatePlan => __('The rate plan name, once when every room has the same one.'),
            self::Inclusions => __('What the rate includes, such as breakfast, once when every room has the same.'),
            self::ExternalReference => __("The booking channel's or agent's reference, when set."),
            self::Itinerary => __('Every stay of a trip, at every lodge, with its dates, reference and price. Only for a booking in a trip; the total, deposit and balance then cover the whole trip.'),
            self::TotalPrice => __('The booking total.'),
            self::DepositPaid => __('Payments so far, less refunds.'),
            self::BalanceDue => __('What is left to pay.'),
            self::CancellationPolicy => __('The cancellation and no-show policy texts.'),
            self::PaymentDetails => __('The bank accounts and the payment notes from Print configuration.'),
        };
    }

    public function section(): ConfirmationLetterSection
    {
        return match ($this) {
            self::Recipient => ConfirmationLetterSection::Recipient,
            self::CancellationPolicy, self::PaymentDetails => ConfirmationLetterSection::Footer,
            default => ConfirmationLetterSection::Booking,
        };
    }

    /** The block whose line this one adds to, or null for a line of its own. */
    public function parent(): ?self
    {
        return match ($this) {
            self::CheckInOutTimes => self::StayDates,
            self::MainGuest, self::RatePlan, self::Inclusions => self::Rooms,
            default => null,
        };
    }

    public function defaultVisible(): bool
    {
        return ! in_array($this, [self::RatePlan, self::BalanceDue, self::PaymentDetails], true);
    }

    /** A locked block always prints. */
    public function isLocked(): bool
    {
        return $this === self::StayDates;
    }

    /**
     * The blocks a booking's Prices switch hides in its preview sheet. The rate plan is a name, not an amount, so it
     * stays.
     *
     * @return list<self>
     */
    public static function switchedByPrices(): array
    {
        return [self::TotalPrice, self::DepositPaid, self::BalanceDue];
    }

    /** A price block never prints for a company booking, whatever the Layout says: a negotiated rate never reaches the guest. */
    public function isPrice(): bool
    {
        return in_array($this, [self::RatePlan, self::TotalPrice, self::DepositPaid, self::BalanceDue, self::PaymentDetails], true);
    }
}
