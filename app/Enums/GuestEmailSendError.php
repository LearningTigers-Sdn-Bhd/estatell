<?php

namespace App\Enums;

/**
 * Why a guest email was skipped or failed. See docs/38-guest-emails/04-sent-emails.md#storage.
 */
enum GuestEmailSendError: string
{
    case AddressRefused = 'address_refused';
    case SendingPaused = 'sending_paused';

    public function label(): string
    {
        return match ($this) {
            self::AddressRefused => __('Address refused'),
            self::SendingPaused => __('Sending paused'),
        };
    }
}
