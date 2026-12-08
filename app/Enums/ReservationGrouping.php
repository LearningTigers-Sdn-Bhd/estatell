<?php

namespace App\Enums;

/**
 * How the reservations list heads its cards and rows (`group_by` in the URL). It changes the order and the headings, not
 * which reservations appear. `ReservationGroups` holds the key, order and heading of each. See
 * docs/12-reservations/18-list-views.md#phase-4-group-by.
 */
enum ReservationGrouping: string
{
    case None = 'none';
    case Status = 'status';
    case Source = 'source';
    case Company = 'company';
    case MarketSegment = 'market_segment';
    case SalesPerson = 'sales_person';
    case ArrivalDate = 'arrival_date';
    case Balance = 'balance';

    public function label(): string
    {
        return match ($this) {
            self::None => __('None'),
            self::Status => __('Status'),
            self::Source => __('Source'),
            self::Company => __('Company'),
            self::MarketSegment => __('Market segment'),
            self::SalesPerson => __('Sales person'),
            self::ArrivalDate => __('Arrival date'),
            self::Balance => __('Balance'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $grouping): array => ['value' => $grouping->value, 'label' => $grouping->label()],
            self::cases(),
        );
    }
}
