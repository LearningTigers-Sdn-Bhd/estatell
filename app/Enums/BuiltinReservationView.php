<?php

namespace App\Enums;

/**
 * The views every property has on the reservations list. Each one lives in code; a property gets a
 * `reservation_views` row for one only once it edits or hides it. They can be edited and hidden, never deleted.
 * Diet is the All rule with every status but Cancelled and a dietary remark, for the kitchen. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
enum BuiltinReservationView: string
{
    case All = 'all';
    case Arrivals = 'arrivals';
    case Departures = 'departures';
    case InHouse = 'in_house';
    case Diet = 'diet';

    public function label(): string
    {
        return match ($this) {
            self::All => __('All'),
            self::Arrivals => __('Arrivals'),
            self::Departures => __('Departures'),
            self::InHouse => __('In house'),
            self::Diet => __('Diet'),
        };
    }

    public function icon(): ReservationViewIcon
    {
        return match ($this) {
            self::All => ReservationViewIcon::CalendarDays,
            self::Arrivals => ReservationViewIcon::LogIn,
            self::Departures => ReservationViewIcon::LogOut,
            self::InHouse => ReservationViewIcon::ConciergeBell,
            self::Diet => ReservationViewIcon::Utensils,
        };
    }

    public function rule(): ReservationViewRule
    {
        return match ($this) {
            self::All, self::Diet => ReservationViewRule::All,
            self::Arrivals => ReservationViewRule::Arrivals,
            self::Departures => ReservationViewRule::Departures,
            self::InHouse => ReservationViewRule::InHouse,
        };
    }

    /**
     * The statuses the view keeps. Empty keeps every status.
     *
     * @return list<ReservationStatus>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::Diet => [ReservationStatus::Confirmed, ReservationStatus::InHouse, ReservationStatus::Completed],
            default => [],
        };
    }

    /**
     * @return list<RemarkKind>
     */
    public function remarkKinds(): array
    {
        return match ($this) {
            self::Diet => [RemarkKind::Dietary],
            default => [],
        };
    }

    /**
     * The view an old tab link opens: `filter[status]` was `arrivals`, `departures`, `in_house` or `dietary`.
     */
    public static function fromLegacyTab(mixed $value): ?self
    {
        return match ($value) {
            'arrivals' => self::Arrivals,
            'departures' => self::Departures,
            'in_house' => self::InHouse,
            'dietary' => self::Diet,
            default => null,
        };
    }
}
