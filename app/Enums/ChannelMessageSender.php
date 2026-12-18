<?php

namespace App\Enums;

/**
 * Who wrote an OTA chat message, as the channel manager says: the guest, the hotel, or the OTA itself.
 */
enum ChannelMessageSender: string
{
    case Guest = 'guest';
    case Property = 'property';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Guest => __('Guest'),
            self::Property => __('Hotel'),
            self::System => __('OTA'),
        };
    }
}
