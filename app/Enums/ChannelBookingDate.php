<?php

namespace App\Enums;

/**
 * Which date the Channel Manager's Bookings date filter reads. See docs/21-channels/08-channel-manager-pages.md#rules.
 */
enum ChannelBookingDate: string
{
    case Arrival = 'arrival';
    case Booked = 'booked';

    public function label(): string
    {
        return match ($this) {
            self::Arrival => __('Arrival'),
            self::Booked => __('Booked'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $date): array => ['value' => $date->value, 'label' => $date->label()], self::cases());
    }
}
