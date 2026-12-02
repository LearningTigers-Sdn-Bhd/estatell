<?php

namespace App\Enums;

/**
 * Where a confirmation letter block prints. The sections keep this order; a block moves only inside its own.
 */
enum ConfirmationLetterSection: string
{
    case Recipient = 'recipient';
    case Booking = 'booking';
    case Footer = 'footer';

    public function label(): string
    {
        return match ($this) {
            self::Recipient => __('Above the letter'),
            self::Booking => __('Your booking box'),
            self::Footer => __('After the letter'),
        };
    }
}
