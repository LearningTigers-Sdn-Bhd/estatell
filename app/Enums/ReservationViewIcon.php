<?php

namespace App\Enums;

/**
 * The icon of a reservations list view tab. The browser maps each value to its Lucide icon; the label names it for
 * screen readers in the icon picker.
 */
enum ReservationViewIcon: string
{
    case CalendarDays = 'calendar-days';
    case LogIn = 'log-in';
    case LogOut = 'log-out';
    case ConciergeBell = 'concierge-bell';
    case Utensils = 'utensils';
    case Star = 'star';
    case Users = 'users';
    case Briefcase = 'briefcase';
    case Clock = 'clock';
    case BedDouble = 'bed-double';
    case Wallet = 'wallet';
    case Tag = 'tag';
    case Flag = 'flag';

    public function label(): string
    {
        return match ($this) {
            self::CalendarDays => __('Calendar'),
            self::LogIn => __('Arriving'),
            self::LogOut => __('Departing'),
            self::ConciergeBell => __('Concierge bell'),
            self::Utensils => __('Meals'),
            self::Star => __('Star'),
            self::Users => __('Guests'),
            self::Briefcase => __('Business'),
            self::Clock => __('Clock'),
            self::BedDouble => __('Bed'),
            self::Wallet => __('Wallet'),
            self::Tag => __('Tag'),
            self::Flag => __('Flag'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $icon): array => ['value' => $icon->value, 'label' => $icon->label()],
            self::cases(),
        );
    }
}
