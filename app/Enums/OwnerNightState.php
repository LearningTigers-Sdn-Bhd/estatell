<?php

namespace App\Enums;

/**
 * One cell of the owner calendar: what a unit does on a day. See docs/36-unit-owners/04-owner-portal.md#calendar-ownercalendar.
 */
enum OwnerNightState: string
{
    case Booked = 'booked';
    case Free = 'free';
    case OwnerStay = 'owner_stay';
    case Blocked = 'blocked';
    case NotOwned = 'not_owned';

    public function label(): string
    {
        return match ($this) {
            self::Booked => __('Booked'),
            self::Free => __('Free'),
            self::OwnerStay => __('Owner stay'),
            self::Blocked => __('Blocked'),
            self::NotOwned => __('Not owned'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $state): array => ['value' => $state->value, 'label' => $state->label()],
            self::cases(),
        );
    }
}
