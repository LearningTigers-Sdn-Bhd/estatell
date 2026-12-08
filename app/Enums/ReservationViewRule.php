<?php

namespace App\Enums;

/**
 * The rule of a reservations list view: which reservations it starts from, before its filters. All keeps the stays in
 * the date range and takes the Status filter; Arrivals and Departures keep the units making the move on one date by
 * the unit rules (To do or Everyone); In house keeps the units staying by the Staying unit rule. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
enum ReservationViewRule: string
{
    case All = 'all';
    case Arrivals = 'arrivals';
    case Departures = 'departures';
    case InHouse = 'in_house';

    public function label(): string
    {
        return match ($this) {
            self::All => __('All'),
            self::Arrivals => __('Arrivals'),
            self::Departures => __('Departures'),
            self::InHouse => __('In house'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $rule): array => ['value' => $rule->value, 'label' => $rule->label()],
            self::cases(),
        );
    }

    /**
     * The movement of the Arrivals and Departures rules, or null for the others.
     */
    public function movement(): ?UnitMovement
    {
        return match ($this) {
            self::Arrivals => UnitMovement::Arrivals,
            self::Departures => UnitMovement::Departures,
            default => null,
        };
    }
}
