<?php

namespace App\Enums;

/**
 * How the reservations list heads its cards and rows (`group_by` in the URL). It changes the order and the headings, not
 * which reservations appear. A room field lists one row per room in place of one per reservation. `ReservationGroups` holds the key, order and heading of each. Property
 * is for group mode only. See docs/12-reservations/18-list-views.md#phase-4-group-by and #phase-5-group-mode.
 */
enum ReservationGrouping: string
{
    case None = 'none';
    case Property = 'property';
    case Status = 'status';
    case Source = 'source';
    case Company = 'company';
    case MarketSegment = 'market_segment';
    case SalesPerson = 'sales_person';
    case ArrivalDate = 'arrival_date';
    case Balance = 'balance';
    case RoomType = 'room_type';
    case RoomGroup = 'room_group';
    case HousekeepingStatus = 'housekeeping_status';
    case MealTime = 'meal_time';

    public function label(): string
    {
        return match ($this) {
            self::None => __('None'),
            self::Property => __('Property'),
            self::Status => __('Status'),
            self::Source => __('Source'),
            self::Company => __('Company'),
            self::MarketSegment => __('Market segment'),
            self::SalesPerson => __('Sales person'),
            self::ArrivalDate => __('Arrival date'),
            self::Balance => __('Balance'),
            self::RoomType => __('Room type'),
            self::RoomGroup => __('Room group'),
            self::HousekeepingStatus => __('Housekeeping status'),
            self::MealTime => __('Meal time'),
        };
    }

    /**
     * Whether the grouping is by a room field, so the list has one row per room or bed.
     */
    public function listsRooms(): bool
    {
        return in_array($this, [self::RoomType, self::RoomGroup, self::HousekeepingStatus, self::MealTime], true);
    }

    /**
     * Whether the values belong to one property (its sources, companies, room types and the like), so in group mode each
     * property has its own groups.
     */
    public function belongsToProperty(): bool
    {
        return in_array($this, [self::Source, self::Company, self::MarketSegment, self::SalesPerson, self::RoomType, self::RoomGroup, self::MealTime], true);
    }

    /**
     * The Group menu. Property only in group mode (`$inGroup`).
     *
     * @return list<array{value: string, label: string, listsRooms: bool}>
     */
    public static function options(bool $inGroup = false): array
    {
        return array_values(array_map(
            fn (self $grouping): array => ['value' => $grouping->value, 'label' => $grouping->label(), 'listsRooms' => $grouping->listsRooms()],
            array_filter(self::cases(), fn (self $grouping): bool => $inGroup || $grouping !== self::Property),
        ));
    }
}
