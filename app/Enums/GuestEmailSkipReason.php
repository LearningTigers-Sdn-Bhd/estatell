<?php

namespace App\Enums;

/**
 * Why a reminder was not sent. See docs/38-guest-emails/05-automatic-emails.md#scheduler.
 */
enum GuestEmailSkipReason: string
{
    case Cancelled = 'cancelled';
    case Paid = 'paid';
    case NoEmail = 'no_email';
    case TurnedOff = 'turned_off';
    case TooLate = 'too_late';
    case AddressRefused = 'address_refused';

    public function label(): string
    {
        return match ($this) {
            self::Cancelled => __('Cancelled'),
            self::Paid => __('Paid'),
            self::NoEmail => __('No email'),
            self::TurnedOff => __('Turned off'),
            self::TooLate => __('Too late'),
            self::AddressRefused => __('Address refused'),
        };
    }
}
