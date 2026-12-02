<?php

namespace App\Enums;

enum PropertyCostCategory: string
{
    case Utilities = 'utilities';
    case Maintenance = 'maintenance';
    case Cleaning = 'cleaning';
    case Supplies = 'supplies';
    case Insurance = 'insurance';
    case Management = 'management';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Utilities => __('Utilities'),
            self::Maintenance => __('Maintenance'),
            self::Cleaning => __('Cleaning'),
            self::Supplies => __('Supplies'),
            self::Insurance => __('Insurance'),
            self::Management => __('Management'),
            self::Other => __('Other'),
        };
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
