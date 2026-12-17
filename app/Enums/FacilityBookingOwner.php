<?php

namespace App\Enums;

/**
 * Who a facility booking belongs to: a room reservation (Room) or a non-room reservation, the event (Event). The
 * Activities & facilities report filters by it with `?owner`. See
 * docs/33-facilities/07-activities.md#booked-on-switch.
 */
enum FacilityBookingOwner: string
{
    case Room = 'room';
    case Event = 'event';

    public function label(): string
    {
        return match ($this) {
            self::Room => __('Room bookings'),
            self::Event => __('Non-room'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $owner): array => ['value' => $owner->value, 'label' => $owner->label()],
            self::cases(),
        );
    }
}
