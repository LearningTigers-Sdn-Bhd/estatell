<?php

namespace App\Enums;

enum PropertyCostCategory: string
{
    case Cleaning = 'cleaning';
    case Laundry = 'laundry';
    case Electricity = 'electricity';
    case Water = 'water';
    case Internet = 'internet';
    case Service = 'service';
    case CheckIn = 'check_in';
    case CheckOut = 'check_out';
    case Utilities = 'utilities';
    case Maintenance = 'maintenance';
    case Supplies = 'supplies';
    case Insurance = 'insurance';
    case Management = 'management';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cleaning => __('Cleaning'),
            self::Laundry => __('Laundry'),
            self::Electricity => __('Electricity'),
            self::Water => __('Water'),
            self::Internet => __('Internet'),
            self::Service => __('Service'),
            self::CheckIn => __('Check-in'),
            self::CheckOut => __('Check-out'),
            self::Utilities => __('Utilities'),
            self::Maintenance => __('Maintenance'),
            self::Supplies => __('Supplies'),
            self::Insurance => __('Insurance'),
            self::Management => __('Management'),
            self::Other => __('Other'),
        };
    }

    /** The categories a statement always lists, even at 0.00. Any other category appears when it has an amount. */
    public function onEveryStatement(): bool
    {
        return in_array($this, [
            self::Cleaning, self::Laundry, self::Electricity, self::Water,
            self::Internet, self::Service, self::CheckIn, self::CheckOut,
        ], true);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $option): array => ['value' => $option->value, 'label' => $option->label()],
            self::cases(),
        );
    }
}
